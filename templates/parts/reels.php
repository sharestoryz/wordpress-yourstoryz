<?php
/**
 * Organism: top bar with tag chips, navigation and archive link, a swipeable row of reel cards, and the player dialog the script opens.
 *
 * @var array{reels: list<array<string, mixed>>, filter_tags: list<string>, archive_url: string, preview: bool, open_in_player: bool, json: string, loader: TemplateLoader} $args  reels as built by ReelsBlock; filter_tags holds the chip labels, empty for no filter; json is the hex-escaped reels list for the player, already safe inside a script element. The bar controls and the dialog stay hidden until the script runs.
 */

use YourStoryz\Frontend\TemplateLoader;

defined('ABSPATH') || exit;

$titleId = wp_unique_id('ys-reels-title-');
?>
<div class="ys-reels__bar">
    <?php if ($args['filter_tags'] !== []) { ?>
        <div class="ys-reels__filter" role="group" aria-label="<?php echo esc_attr__('Filter by tag', 'yourstoryz'); ?>" hidden data-ys-reels-filter>
            <button type="button" class="ys-reels__chip" aria-pressed="true" data-tag=""><?php echo esc_html__('All', 'yourstoryz'); ?></button>
            <?php foreach ($args['filter_tags'] as $name) { ?>
                <button type="button" class="ys-reels__chip" aria-pressed="false" data-tag="<?php echo esc_attr($name); ?>">#<?php echo esc_html($name); ?></button>
            <?php } ?>
        </div>
    <?php } ?>
    <div class="ys-reels__actions">
        <?php if ($args['archive_url'] !== '') { ?>
            <a class="ys-reels__all" href="<?php echo esc_url($args['archive_url']); ?>"><?php echo esc_html__('View all stories', 'yourstoryz'); ?></a>
        <?php } ?>
        <div class="ys-reels__nav" hidden data-ys-reels-nav>
            <button type="button" class="ys-reels__control" aria-label="<?php echo esc_attr__('Previous reels', 'yourstoryz'); ?>" data-ys-reels-prev>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14.5 5.5 8 12l6.5 6.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
            <button type="button" class="ys-reels__control" aria-label="<?php echo esc_attr__('Next reels', 'yourstoryz'); ?>" data-ys-reels-next>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9.5 5.5 6.5 6.5-6.5 6.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
        </div>
    </div>
</div>
<ul class="ys-reels__track" data-ys-reels-track>
    <?php foreach ($args['reels'] as $index => $reel) {
        $args['loader']->part('reel-card', $reel + ['index' => $index, 'preview' => $args['preview']]);
    } ?>
</ul>
<?php if ($args['open_in_player']) { ?>
    <script type="application/json" data-ys-reels-data><?php echo $args['json']; ?></script>
    <dialog class="ys-reels__dialog" aria-labelledby="<?php echo esc_attr($titleId); ?>" data-ys-reels-dialog>
        <div class="ys-reels__backdrop" aria-hidden="true" data-ys-reels-backdrop></div>
        <div class="ys-reels__lightbox">
            <button type="button" class="ys-reels__control ys-reels__control--close" aria-label="<?php echo esc_attr__('Close', 'yourstoryz'); ?>" data-ys-reels-close>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            </button>
            <button type="button" class="ys-reels__control ys-reels__control--prev" aria-label="<?php echo esc_attr__('Previous reel', 'yourstoryz'); ?>" data-ys-reels-step="-1">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14.5 5.5 8 12l6.5 6.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
            <div class="ys-reels__player">
                <div class="ys-reels__stage" data-ys-reels-stage>
                    <video class="ys-reels__video" playsinline data-ys-reels-video></video>
                </div>
                <div class="ys-reels__segments" aria-hidden="true" data-ys-reels-segments></div>
                <button type="button" class="ys-reels__control ys-reels__control--sound" aria-label="<?php echo esc_attr__('Turn sound on', 'yourstoryz'); ?>" data-label-on="<?php echo esc_attr__('Turn sound on', 'yourstoryz'); ?>" data-label-off="<?php echo esc_attr__('Turn sound off', 'yourstoryz'); ?>" data-ys-reels-sound>
                    <svg class="ys-reels__icon-muted" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9.5v5h3.5L12 18.5v-13L7.5 9.5z" fill="currentColor"/><path d="m16 9.5 5 5m0-5-5 5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                    <svg class="ys-reels__icon-sound" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9.5v5h3.5L12 18.5v-13L7.5 9.5z" fill="currentColor"/><path d="M15.5 9a4.5 4.5 0 0 1 0 6m2.5-8.5a8 8 0 0 1 0 11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                </button>
            </div>
            <div class="ys-reels__info">
                <p class="ys-reels__count" data-ys-reels-count></p>
                <h2 class="ys-reels__heading" id="<?php echo esc_attr($titleId); ?>" data-ys-reels-title></h2>
                <p class="ys-reels__excerpt" data-ys-reels-excerpt></p>
                <ul class="ys-reels__tags" data-ys-reels-tags></ul>
                <p class="ys-reels__meta"><time data-ys-reels-date></time></p>
                <a class="ys-reels__read" href="#" data-ys-reels-read><?php echo esc_html__('Read the story', 'yourstoryz'); ?><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-5.5-6 6 6-6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
                <p class="ys-reels__hint ys-reels__hint--touch"><?php echo esc_html__('Swipe for the next reel', 'yourstoryz'); ?></p>
                <p class="ys-reels__hint ys-reels__hint--keys"><?php echo esc_html__('Use the arrow keys to browse and Escape to close', 'yourstoryz'); ?></p>
            </div>
            <button type="button" class="ys-reels__control ys-reels__control--next" aria-label="<?php echo esc_attr__('Next reel', 'yourstoryz'); ?>" data-ys-reels-step="1">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9.5 5.5 6.5 6.5-6.5 6.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
        </div>
    </dialog>
<?php } ?>
