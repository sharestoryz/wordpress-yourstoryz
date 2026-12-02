<?php
/**
 * Molecule: portrait story card with a language chip, play icon, title and date over the thumbnail, and a silent preview video.
 *
 * @var array{url: string, title: string, thumbnail_url: string, date: string, date_iso: string, lang: string, video_url: string, tags: list<array{name: string, url: string}>, index: int, preview: bool, loader: TemplateLoader} $args  thumbnail_url, lang and video_url may be empty; index is the position in the reels payload; preview adds the video element, which loads its data-src only when the script plays it.
 */

use YourStoryz\Frontend\TemplateLoader;

defined('ABSPATH') || exit;

$tags = array_column($args['tags'], 'name');
?>
<li class="ys-reel" data-ys-reel data-index="<?php echo esc_attr((string) $args['index']); ?>" data-ys-tags="<?php echo esc_attr((string) wp_json_encode($tags)); ?>">
    <a class="ys-reel__link" href="<?php echo esc_url($args['url']); ?>" data-ys-reel-link>
        <?php if ($args['thumbnail_url'] !== '') { ?>
            <img class="ys-reel__image ys:absolute ys:inset-0 ys:size-full ys:object-cover" src="<?php echo esc_url($args['thumbnail_url']); ?>" alt="" loading="lazy">
        <?php } ?>
        <?php if ($args['preview'] && $args['video_url'] !== '') { ?>
            <video class="ys-reel__video ys:absolute ys:inset-0 ys:size-full ys:object-cover" muted loop playsinline preload="none" tabindex="-1" aria-hidden="true" data-src="<?php echo esc_url($args['video_url']); ?>"></video>
        <?php } ?>
        <?php if ($args['lang'] !== '') { ?>
            <span class="ys-reel__lang ys:absolute ys:left-3 ys:top-3"><?php echo esc_html($args['lang']); ?></span>
        <?php } ?>
        <?php $args['loader']->part('play-icon', ['class' => 'ys:absolute ys:right-3 ys:top-3 ys:size-9']); ?>
        <span class="ys-reel__caption ys:absolute ys:inset-x-0 ys:bottom-0 ys:flex ys:flex-col ys:gap-1 ys:px-4 ys:pb-4 ys:pt-16">
            <span class="ys-reel__title ys:text-base ys:leading-tight ys:font-bold ys:text-balance ys:break-words"><?php echo esc_html($args['title']); ?></span>
            <time class="ys:text-xs ys:opacity-80" datetime="<?php echo esc_attr($args['date_iso']); ?>"><?php echo esc_html($args['date']); ?></time>
        </span>
        <span class="ys-reel__progress ys:absolute ys:inset-x-4 ys:bottom-2" aria-hidden="true"><span class="ys-reel__progress-fill"></span></span>
    </a>
</li>
