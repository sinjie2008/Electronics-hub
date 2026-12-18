<?php

declare(strict_types=1);

namespace Modules\Catalog\Support;

use Illuminate\Database\Connection;
use Modules\Catalog\Http\CatalogApiException;

/** Explicit installation only. HTTP requests never provision or alter this schema. */
final class MediaSchema
{
    public const VERSION = 1;

    public static function isInstalled(Connection $db): bool
    {
        $count = (int) $db->scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('media_asset','media_alias','media_relationship','media_batch','media_batch_item','media_audit_event')");

        return $count === 6;
    }

    public static function requireInstalled(Connection $db): void
    {
        if (! self::isInstalled($db)) {
            throw new CatalogApiException('MEDIA_NOT_INSTALLED', 'Media Library data has not been initialized yet.', 503);
        }
    }
}
