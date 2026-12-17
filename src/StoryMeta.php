<?php

declare(strict_types=1);

namespace YourStoryz;

/**
 * Meta keys written on imported story posts, and DEPARTMENT_ID also on department terms.
 */
final class StoryMeta
{
    public const SOURCE_ID = '_ysz_source_id';

    public const LANG = '_ysz_lang';

    public const CONTENT_ID = '_ysz_content_id';

    public const VIDEO_ID = '_ysz_video_id';

    public const VIDEO_URL = '_ysz_video_url';

    public const ORIENTATION = '_ysz_orientation';

    public const AUTHOR = '_ysz_author';

    public const UPDATED_AT = '_ysz_updated_at';

    public const THUMBNAIL_FAILED = '_ysz_thumbnail_failed';

    /**
     * On a post: its department was assigned once, so a department an editor removed is not added back.
     */
    public const DEPARTMENT_ID = '_ysz_department_id';
}
