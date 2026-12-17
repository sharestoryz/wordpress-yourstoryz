# YourStoryz WordPress plugin

Connects a WordPress site to a YourStoryz account.

- Admin menu **Stories**, below Posts: the imported stories (post type `yourstoryz_story`, public at `/stories/`), with
  their **Tags** and **Departments**. Stories come only from the import: nobody can add one by hand.
- Admin menu **YourStoryz**, for administrators:
  - **Settings**: API token, connection test, source (a company's own stories and none, all or selected departments).
  - **Preview**: read-only list of the video stories of the selected source, plus the **Import now** button.

The **Autoplay** setting (off by default) makes the story video start by itself, muted and inline, in the classic template and the `yourstoryz/video` block.

Stories are imported daily by WP-Cron (`yourstoryz_import`) or on demand. Existing posts are never overwritten and permanently deleted stories are not re-imported.

The API keeps a company's stories and its departments' stories apart: `companies/{id}/stories` returns only the company's own stories. `yourstoryz_source` therefore holds `company_id`, `include_company`, `departments` (`none`, `all` or `selected`) and `department_ids`, and `StoryCatalog` fetches each endpoint and remembers which department a story came from. A source saved by 2.3 or earlier (`company_id` plus an optional `department_id`) is read as the company's own stories, or as only that department.

Each department becomes a term of the `yourstoryz_department` taxonomy, linked by the term meta `_ysz_department_id` (`DepartmentTerms`). Its page is at `/<story slug>/department/<term slug>/`; a renamed department gets its new name but keeps its slug. The taxonomy is registered before the post type, because the story's attachment rewrite rule would otherwise match these URLs. The import also gives existing posts their department, once: the post meta `_ysz_department_id` records it, so a department an editor removes stays removed. Uninstall keeps the terms, like the posts.

The Latest stories and Reels blocks have a "Stories from" setting (`storiesFrom`: `all`, `company` or `department`, plus the term slug in `department`), shared through `Frontend\StoriesFrom`. `company` means stories without a department term. A homepage row per department is one block per department.

Each story becomes one post. `PostPlanner` takes the news text in the site language (`get_locale()`), else the English one, else the only news text; without one the post gets the story's title and description, labelled English. The other news texts follow below it, each as a separator plus a `section.ys-translation` group block with the text's title as heading (`MarkdownToBlocks::translation()`). A story that already has a post is skipped, also when versions up to 2.3 gave it one post per language, and `yourstoryz_deleted_stories` holds story ids (older `id|lang` entries count for their whole story).

Requires WordPress 6.4+ and PHP 8.3+. The entry file `YourStoryz.php` and `uninstall.php` stay parseable on PHP 7.4 so older installs get a notice instead of a fatal error.

## Development

```bash
composer install          # installs dependencies and runs Strauss (post-install hook)
composer prefix-namespaces # re-run Strauss: prefixes the SDK into vendor-prefixed/ (YourStoryz\Vendor\)
composer test             # Pest (use XDEBUG_MODE=off for speed)
composer format           # Pint
composer build            # bin/build-zip.sh -> build/yourstoryz-<version>.zip
npm ci && npm run build   # Tailwind v4 -> assets/build/frontend.css
```

`assets/build/frontend.css` is gitignored and loaded only on story pages. Run the npm build before testing the front end; `bin/build-zip.sh` builds it for the release zip.

## Releasing

`.github/workflows/deploy.yml` publishes the plugin to WordPress.org (`plugins.svn.wordpress.org/yourstoryz`).

1. Set the new version in `YourStoryz.php` (the `Version` header and `YOURSTORYZ_VERSION`) and as `Stable tag` in `readme.txt`, and add a changelog and upgrade notice entry. Merge this into `2.x`.
2. Create a GitHub release on `2.x` whose tag is the version without a `v`, e.g. `2.1.0`.
3. The workflow checks that the tag, the plugin header and the `Stable tag` match, builds the zip with `bin/build-zip.sh`, and commits `build/yourstoryz/` to SVN `trunk` and `tags/<version>`. It then attaches the zip to the GitHub release.

The workflow needs the repository secrets `SVN_USERNAME` and `SVN_PASSWORD` for the `concept7` WordPress.org account. Generate the SVN password in that account's profile under Account & Security; it is not the login password. To try it without publishing, run the workflow by hand (Actions → Deploy to WordPress.org → Run workflow): this is a dry run that builds and prepares the SVN commit but doesn't commit. Pre-releases are skipped. The plugin page icons, banners and screenshots in SVN `assets/` are left untouched.

## Translations

All text in the code is English. `languages/` holds the template (`yourstoryz.pot`) and the Dutch, German and French translations: a `.po` source, a compiled `.mo` for PHP and a `.json` per block editor script. `Translations` loads them; language packs from translate.wordpress.org in `wp-content/languages/plugins` take precedence. German uses "du" and French "vous", like WordPress core.

After adding or changing a string, regenerate the files with WP-CLI:

```bash
wp i18n make-pot . languages/yourstoryz.pot --domain=yourstoryz --exclude=vendor,vendor-prefixed,node_modules,tests,build,assets/build,languages
wp i18n update-po languages/yourstoryz.pot languages/   # then translate the new strings in each .po
wp i18n make-mo languages
wp i18n make-json languages --no-purge
```

`tests/Unit/LanguagesTest.php` fails when a string is missing from the template, untranslated, or has different placeholders, and when a `.mo` or `.json` file is missing or stale.

## Front end

### Tailwind

Tailwind v4 with `prefix(ys)`: all classes carry the `ys:` prefix (`ys:flex`, `ys:text-lg`), no preflight, so the theme is not affected. The stylesheet scans only `templates/` and `src/Frontend/` (`source(none)` plus `@source`). Add new classes there and rebuild.

### Theme override (classic themes)

Copy a template to your theme and edit it:

```
{theme}/yourstoryz/single-story.php
{theme}/yourstoryz/archive-story.php
{theme}/yourstoryz/parts/<name>.php   (author-line, pagination, story-card, tag-list)
```

### Block themes

On WordPress 6.7+ the plugin registers the block templates `single-yourstoryz_story` and `archive-yourstoryz_story`, editable in the site editor, and the blocks `yourstoryz/latest-stories`, `yourstoryz/reels`, `yourstoryz/selected-story`, `yourstoryz/video`, `yourstoryz/current-story` and `yourstoryz/all-stories` (the last two are what the single and archive templates show, and the editor offers them only in the site editor). `BlockCategory` puts them all in a YourStoryz inserter category. Every block ships its own `editor.js` (no build step) and is registered with `register_block_type()` from its `block.json`, so the editor knows them on every supported WordPress version; none relies on `autoRegister` (WordPress 7.0+). The shortcodes `[yourstoryz_stories count columns tag archive_link]` and `[yourstoryz_story id]` render the same blocks through `render_block()`. On WordPress 6.4-6.6 block themes get the video prepended to the story content.

`vendor-prefixed/` is generated and must exist for the plugin to load. The release zip contains `YourStoryz.php`, `uninstall.php`, `readme.txt`, `src/`, `templates/`, `blocks/`, `languages/`, `vendor-prefixed/` and `assets/` (`admin/`, `images/`, `js/` and the generated `build/`).

The archive and single url slug is the `yourstoryz_slug` option (default `stories`), set on the settings page. A change sets `yourstoryz_flush_rewrite`; `PostType` flushes the rewrite rules once on the next `init` after re-registering the post type.

## Local site (lerd)

The test site is `https://yourstoryz-wp.test` (PHP 8.4).

1. Symlink this directory into the site: `ln -s <path-to>/wordpress-yourstoryz <site>/wp-content/plugins/yourstoryz`.
2. Run `composer install` in the plugin directory so `vendor-prefixed/` exists.
3. Activate **YourStoryz** under Plugins and open the YourStoryz menu.

## Structure

```
YourStoryz.php      Plugin header, PHP version guard, bootstrap
uninstall.php       Removes options (incl. legacy), transients and cron events on deletion
src/Upgrade/        Upgrader: carries 1.3.2 and 2.0.x settings over on update
src/Plugin.php      Wires hooks and boots the admin
src/Settings.php    API token option (yourstoryz_token)
src/SourceSettings.php  Company/department option (yourstoryz_source) and cached lists
src/Source.php      Value object for the selected source
src/StoryCatalog.php    Fetches and caches stories
src/PostType.php    Post type yourstoryz_story and its (configurable) rewrite slug
src/ReservedSlugs.php   Checks a story slug against WordPress, pages, post types and taxonomies
src/Import/         Importer, runner (cron + lock), post planner, deleted-story registry
src/Frontend/       Template loader, block templates, block category, the blocks, editor-request detection, shortcodes, assets
templates/          Classic theme templates and parts (theme-overridable)
blocks/             Block definitions (yourstoryz/latest-stories, reels, selected-story, video, current-story, all-stories)
src/Admin/          Menu, settings page, source section, preview page, notices
src/Api/            Gateway around the SDK, story mapper, DTOs
tests/Unit/         Pest + Brain Monkey tests
bin/build-zip.sh    Release zip
```

## Uninstall

`uninstall.php` deletes `yourstoryz_token`, `yourstoryz_source`, `yourstoryz_import_status`, `yourstoryz_auto_import`, `yourstoryz_import_interval`, `yourstoryz_autoplay`, the `yourstoryz_import_lock` option, `yourstoryz_db_version`, `yourstoryz_upgrade_notice`, the options of 1.3.2 and 2.0.x (`yourstoryz_plugin_change_token`, `yourstoryz_api_token`, `yourstoryz_storiable_type`, `yourstoryz_storiable_id`, `yourstoryz_plugin_filter_on_department`, `yourstoryz_plugin_autoplay`, `yourstoryz_enable_cron`, `yourstoryz_cron_interval`, `yourstoryz_processed_ids`) and all other `yourstoryz_*` transients (value and timeout rows), and clears the `yourstoryz_import`, `yourstoryz_cron_event` and `yourstoryz_api_fetch` cron events. Imported story posts and their attachments are kept, and so are `yourstoryz_deleted_stories` and `yourstoryz_legacy_imports`, so a reinstall does not re-import deleted stories or duplicate legacy imports. Multisite is not handled: on a network install only the current site is cleaned.
