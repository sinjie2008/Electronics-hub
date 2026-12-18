<?php

declare(strict_types=1);

namespace Modules\Catalog\Console;

use Illuminate\Console\Command;
use Modules\Catalog\Repositories\MediaRepository;
use Modules\Catalog\Services\MediaIndexService;
use Modules\Catalog\Support\Db;
use Modules\Catalog\Support\MediaSchema;
use Modules\Catalog\Support\MediaStorageRegistry;

final class CatalogMediaCommand extends Command
{
    protected $signature = 'catalog:media {action=status : status or index}';

    protected $description = 'Check the Catalog media schema or index existing files and references in place';

    public function handle(): int
    {
        $action = $this->argument('action');
        if (! in_array($action, ['status', 'index'], true)) {
            $this->error('Use status or index. Install the schema through the Catalog migrations.');

            return self::INVALID;
        }
        $db = Db::connection();
        $ready = MediaSchema::isInstalled($db);
        if ($action === 'status' || ! $ready) {
            $this->line($ready ? 'Media schema is installed.' : 'Media schema is not installed.');

            return $action === 'status' ? self::SUCCESS : self::FAILURE;
        }
        $index = new MediaIndexService(new MediaRepository($db), new MediaStorageRegistry);
        $cursor = 0;
        $phase = 'disk';
        do {
            $result = $index->scan(null, $cursor, 100, $phase);
            $this->line(MediaRepository::json($result));
            $cursor = (int) $result['nextCursor'];
            $phase = $result['nextPhase'];
        } while ($phase !== null);

        return self::SUCCESS;
    }
}
