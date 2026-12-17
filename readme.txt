=== YourStoryz ===
Contributors: concept7
Tags: api, freemium
Requires at least: 6.4
Requires PHP: 8.3
Tested up to: 7.2
Stable tag: 2.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Imports the video stories from your YourStoryz account and shows them on your site.

== Description ==
The YourStoryz plugin connects your WordPress site to your YourStoryz account.

* Settings page to store your API token and test the connection.
* Choose the source: a company's own stories, the stories of all or selected departments, or both. A site can also show only one department, for example an event.
* Preview page that lists the video stories of the selected source (read-only).
* Import: stories are imported as posts of the `yourstoryz_story` post type, on a schedule via WP-Cron (switch it on or off and pick hourly, twice daily, daily or weekly) or on demand with the "Import now" button. Choose whether imported stories become drafts or are published immediately.
* One post per story, in the language of your site: the story's news text in that language, otherwise the English one, otherwise its only news text. A story without such a text gets its own title and description, labelled English. The story's other news texts follow below it in the same post, each under its own title.
* Stories are shown at `/stories/` (archive) and `/stories/your-story/` (single), with tags and the video embedded.
* Every department gets its own page at `/stories/department/your-department/` with the stories of that department. Stories imported earlier get their department at the next import.
* Works with classic and block themes. Classic themes can override the templates by copying them to `{theme}/yourstoryz/single-story.php`, `{theme}/yourstoryz/archive-story.php` and `{theme}/yourstoryz/parts/<name>.php`. Block themes (WordPress 6.7+) can edit the story templates, including the Department stories template, in the site editor with the Current story, All stories and Story video blocks.

= Blocks and shortcodes =
All blocks are in the YourStoryz category of the block inserter.

* Block "Latest stories" (`yourstoryz/latest-stories`): the newest stories in a grid. Settings: number of stories (1-24), columns (1-4), an optional tag, stories from (all, only the company's own stories, or one department) and a link to all stories, or to the department's page. Add one block per department to show a row for each department on your homepage.
* Block "Reels" (`yourstoryz/reels`): portrait stories in a swipeable row; a click opens them in a player. Settings: number of reels (3-20), an optional tag, stories from (all, the company's own stories, or one department), tag filter buttons, a link to all stories, a muted preview and whether a click opens the player or the story page. Two styles, Standard and Stage, and wide or full width.
* Block "Selected story" (`yourstoryz/selected-story`): one story you choose, with video, title and text.
* Block "Current story" (`yourstoryz/current-story`): the story of the current page with related stories below it. Used in the "Single story" template.
* Block "All stories" (`yourstoryz/all-stories`): all stories with a featured story and page links. Used in the "Story overview" template.
* Block "Story video" (`yourstoryz/video`): the video of the current story, in a story template or a Query Loop of stories.
* Shortcode `[yourstoryz_stories count="6" columns="3" tag="" from="all" department="" archive_link="1"]`: same output as the "Latest stories" block. `tag` is a tag slug; `from` is `all` or `company` (only the company's own stories); `department` is the slug of a department and shows only its stories; `archive_link` accepts 1, 0, true, false, yes or no.
* Shortcode `[yourstoryz_story id="123"]`: same output as the "Selected story" block. `id` is the post ID of a published story.

Existing posts are never overwritten by the import, and stories you permanently delete are not imported again.

On uninstall the plugin removes its settings, the import schedule and cached data. Imported story posts, their images and the departments stay in your site.

== Installation ==
1. Upload the `yourstoryz` folder to `/wp-content/plugins/`.
2. Activate the plugin through the \'Plugins\' menu in WordPress.
3. Configure your API key and settings from the YourStoryz menu.

== Frequently Asked Questions ==
= How do I get an API key? =
Create an account at https://yourstoryz.com (or in the YourStoryz app), log in to the dashboard and go to Authentication > Personal Access Tokens. Create a token and paste it on the plugin settings page, which repeats these steps.

= Why is my API key validation failing? =
Ensure the key is correct and has required permissions.

= Where are the thumbnails and videos stored? =
Thumbnails are saved in your media library. Videos are not stored on your site: they play from YourStoryz.

= Where can I get support? =
Contact YourStoryz support at https://yourstoryz.com/contact/.

= Existing pages are not changed =
The import only creates new story posts. It never edits your existing pages or posts, and it never overwrites a story post that was already imported, so your own edits are kept. The story templates only apply to the story post type.

= Can I change the url of the stories? =
Yes. On the settings page, change the "URL slug" (default `stories`). The archive and the single stories then live at `/<slug>/` and `/<slug>/<story>/`. An empty slug, or a slug already used by a page, post, post type, taxonomy or WordPress itself, is refused and the previous slug is kept.

= How do I change the look of a story? =
Classic themes: copy `templates/single-story.php` or `templates/archive-story.php` from the plugin to `{theme}/yourstoryz/` in your theme. Block themes: edit the "Single story" and "Story overview" templates in the site editor.

== Third party integrations ==
This plugins relies on the Yourstoryz API to fetch your personal content. You need an API key to use this plugin.
The API key can be obtained by creating an account on the YourStoryz platform. You can sign up at https://dashboard.yourstoryz.com/en/register or via the YourStoryz app available on iOS and Android.
The terms and conditions for the API can be found at https://yourstoryz.com/wp-content/uploads/2023/12/yourstoryz-termsconditions-apple-eula-2022.pdf
The privacy policy can be found at https://yourstoryz.com/privacy-policy-cookies/

== Changelog ==
= 2.4.0 =
* One post per story, in the language of your site: the story's news text in that language, otherwise the English one, otherwise its only news text. The other news texts follow below it in the same post, each under its own title. This replaces one post per language with a Dutch fallback.
* A story without news texts gets its own title and description, labelled English.
* Stories that an earlier version imported per language are not imported again, and posts already imported are not changed.
* Choose the source: the company's own stories, all departments (including ones added later) or selected departments, or a combination. "Entire company" used to import only the company's own stories, not those of its departments. A source saved by 2.3 keeps importing the same stories.
* The preview shows the department of each story.
* Every department gets its own page at `/stories/department/your-department/`, with its own "Department stories" template in block themes. Stories imported earlier get their department at the next import. A renamed department keeps its URL.
* Latest stories and Reels have a "Stories from" setting: all stories, the company's own stories or one department. With a department, the link to all stories goes to the department's page. The `[yourstoryz_stories]` shortcode takes `from="company"` or `department="your-department"`.
* Stories have their own admin menu below Posts, with Tags and Departments. Stories can no longer be added by hand: they come only from the import. The YourStoryz menu with Settings and Preview is for administrators only.
* The new texts are translated into Dutch, German and French.

= 2.3.0 =
* Clearer block names that say where the stories come from. "Stories overview" (`yourstoryz/stories`) is now "Latest stories" (`yourstoryz/latest-stories`), and "Story" (`yourstoryz/story`) is now "Selected story" (`yourstoryz/selected-story`).
* The template block "Story page" (`yourstoryz/story-page`) is split into "Current story" (`yourstoryz/current-story`) for the "Single story" template and "All stories" (`yourstoryz/all-stories`) for the "Story overview" template.
* Blocks with the old names no longer show anything: add them again with the new names. The plugin's own story templates and the shortcodes keep working.
* All YourStoryz blocks are in their own YourStoryz category in the block inserter.
* The new texts are translated into Dutch, German and French.

= 2.2.0 =
* New block "Reels" (`yourstoryz/reels`): portrait (9:16) stories in a swipeable row. A click opens a player: fullscreen with swipe and tap on phones, a lightbox with arrow keys and Escape on desktop.
* The row has optional tag filter buttons, a link to all stories and a muted preview that plays on hover, or on phones when a reel is in view, never with reduced motion.
* Two block styles, Standard (follows the theme's colours) and Stage (a dark stage), and wide or full width.
* Without JavaScript every reel links to its story page. Password-protected stories are left out.
* Available in English, Dutch, German and French.

= 2.1.0 =
Full rebuild of the plugin on top of the YourStoryz PHP SDK. Requires PHP 8.3 and WordPress 6.4.
* Stories are imported as their own post type, `yourstoryz_story`: one post per news text per language, with a Dutch fallback. Existing posts are never overwritten.
* Story overview and story page for classic and block themes (overridable in your theme), with a featured story, story cards and a play button on the video.
* New settings page in four steps (connection, source, import, display) with a connection test, company and department selection, an "Import now" button and a setup guide, plus a preview page.
* Import schedule: switch it on or off and choose hourly, twice daily, daily or weekly.
* Optional muted autoplay for the story video.
* New block "Stories overview" (`yourstoryz/stories`): a grid of the newest stories with a chosen number, columns and tag.
* New block "Story" (`yourstoryz/story`): show one chosen story with video, title and content.
* New shortcodes `[yourstoryz_stories]` and `[yourstoryz_story id="123"]`, with the same output as the blocks.
* The url slug of the stories (default `stories`) is configurable on the settings page.
* Automatic upgrade from 1.3.x: the token, source, autoplay and import schedule are kept, and stories the old version already imported are not imported again. Posts created by older versions stay as normal posts.
* Available in English, Dutch, German and French.
* Uninstall removes the settings, import lock and schedule; imported posts and images are kept.

= 1.0 =
Initial release.
= 1.1 =
Small bugfix and add support for markdown content.
= 1.2 =
Small bugfix
= 1.3 =
Small bugfix
= 1.3.1 =
Add horizontal/vertical styling for video embed
= 1.3.2 =
Typo fix

== Upgrade Notice ==
= 2.4.0 =
One post per story in your site's language, and departments: choose which to import, give each its own page and show them in Latest stories and Reels. Stories already imported stay as they are.

= 2.3.0 =
The blocks are renamed. Stories overview, Story and Story page blocks you added yourself show nothing until you replace them with Latest stories, Selected story, Current story or All stories.

= 2.2.0 =
Adds the Reels block: portrait stories in a swipeable row with a player.

= 2.1.0 =
Major rebuild, requires PHP 8.3+ and WordPress 6.4+. Your settings are carried over automatically. Previously imported posts are kept and not imported again.
