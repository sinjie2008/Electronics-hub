<?php

declare(strict_types=1);

namespace Modules\Catalog\Support;

use Modules\Catalog\Http\CatalogApiException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

final class MediaCompilerProcess
{
    /** @param list<string> $arguments
     * @return array{exitCode:int,stdout:string,stderr:string}
     */
    public static function run(array $arguments, string $directory): array
    {
        $process = new Process($arguments, $directory, ['openin_any' => 'p', 'openout_any' => 'p'], null, 60);
        $size = 0;
        try {
            $exit = $process->run(static function (string $type, string $chunk) use (&$size): void {
                $size += strlen($chunk);
                if ($size > 1048576) {
                    throw new CatalogApiException('COMPILER_OUTPUT_LIMIT', 'The renderer produced too much diagnostic output.', 422);
                }
            });

            return ['exitCode' => $exit, 'stdout' => $process->getOutput(), 'stderr' => $process->getErrorOutput()];
        } catch (ProcessTimedOutException) {
            throw new CatalogApiException('COMPILER_TIMEOUT', 'The PDF renderer exceeded its time limit.', 422);
        } finally {
            if ($process->isRunning()) {
                $process->stop(0);
            }
        }
    }
}
