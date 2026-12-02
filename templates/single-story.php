<?php
/**
 * Single story page. Override by copying to {theme}/yourstoryz/single-story.php,
 * or override only a part, e.g. {theme}/yourstoryz/parts/story-article.php.
 */

use YourStoryz\Frontend\StoryPage;

defined('ABSPATH') || exit;

get_header();
?>
<main>
    <?php
    while (have_posts()) {
        the_post();
        echo (new StoryPage)->single(get_post());
    }
?>
</main>
<?php
get_footer();
