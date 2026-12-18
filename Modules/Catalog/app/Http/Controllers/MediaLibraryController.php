<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Catalog\Http\CatalogApiException;
use Modules\Catalog\Http\MediaAccess;
use Modules\Catalog\Http\MediaInput;
use Modules\Catalog\Http\RequestInput;
use Modules\Catalog\Repositories\MediaRepository;
use Modules\Catalog\Services\MediaAssignmentService;
use Modules\Catalog\Services\MediaBatchService;
use Modules\Catalog\Services\MediaIndexService;
use Modules\Catalog\Services\MediaLibraryService;
use Modules\Catalog\Services\MediaMappingService;
use Modules\Catalog\Support\Config;
use Modules\Catalog\Support\Db;
use Modules\Catalog\Support\MediaRuntime;
use Modules\Catalog\Support\MediaSchema;
use Modules\Catalog\Support\MediaStorageRegistry;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Throwable;

final class MediaLibraryController
{
    public const METHODS = [
        'capabilities' => ['GET'], 'list' => ['GET'], 'details' => ['GET'], 'folders' => ['GET'], 'targets' => ['GET'], 'relationships' => ['GET'],
        'download' => ['GET', 'HEAD'], 'preview' => ['GET', 'HEAD'], 'batches' => ['GET', 'POST'], 'upload' => ['POST'], 'batch-cancel' => ['POST'], 'batch-reuse' => ['POST'],
        'attach' => ['POST'], 'detach' => ['POST'], 'mapping-validate' => ['POST'], 'mapping-apply' => ['POST'], 'mapping-rollback' => ['POST'],
        'index' => ['POST'], 'asset' => ['DELETE'], 'restore' => ['POST'], 'purge' => ['POST'],
    ];

    public function __construct(private RequestInput $input) {}

    /** Public delivery only for explicitly registered public aliases; no directory listing. */
    public function publicDownload(Request $request): Response
    {
        $query = $request->query->all();
        try {
            MediaInput::scalars($query, ['path']);
            if (! in_array($this->input->method(), ['GET', 'HEAD'], true)) {
                throw new CatalogApiException('METHOD_NOT_ALLOWED', 'Method not allowed.', 405);
            }
            $locator = $request->route('asset') !== null
                ? '__library__/'.$request->route('asset').'/'.$request->route('filename')
                : (string) ($query['path'] ?? '');
            if (! str_starts_with($locator, '__library__/')) {
                throw new CatalogApiException('MEDIA_NOT_FOUND', 'Media file not found.', 404);
            }
            $db = Db::connection();
            $path = MediaRuntime::aliasPath($db, $locator);
            if ($path === null) {
                throw new CatalogApiException('MEDIA_NOT_FOUND', 'Media file not found.', 404);
            }
            $mime = mime_content_type($path) ?: 'application/octet-stream';
            $response = response()->file($path, [
                'Content-Type' => $mime,
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "sandbox; default-src 'none'",
            ]);
            if (! in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif', 'image/bmp', 'application/pdf', 'model/gltf-binary'], true)) {
                $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT);
            }

            return $response;
        } catch (Throwable) {
            return response('', 404);
        }
    }

    public function run(Request $request): Response
    {
        $correlationId = $this->input->correlationId();
        $query = $request->query->all();
        try {
            $action = (string) $request->route('media_action');
            $method = $this->input->method();
            $methods = self::METHODS;
            if (! isset($methods[$action])) {
                throw new CatalogApiException('NOT_FOUND', 'Media API route not found.', 404);
            }
            if (! in_array($method, $methods[$action], true)) {
                $allow = implode(', ', $methods[$action]);
                throw new CatalogApiException('METHOD_NOT_ALLOWED', 'Method not allowed.', 405);
            }
            $permission = match ($action) {
                'upload','batch-cancel','batch-reuse' => 'upload', 'attach','detach','targets','mapping-validate','mapping-apply','mapping-rollback' => 'attach',
                'asset','restore' => 'trash','purge' => 'purge','index' => 'index',
                'batches' => $method === 'POST' ? 'upload' : 'view', default => 'view',
            };
            $identity = MediaAccess::requirePermission($permission);
            $actor = (string) $identity['actor'];
            $db = Db::connection();
            MediaSchema::requireInstalled($db);
            $repository = new MediaRepository($db);
            $storage = new MediaStorageRegistry;
            $library = new MediaLibraryService($repository, $storage);
            $assignment = new MediaAssignmentService($repository, $storage);
            $batches = new MediaBatchService($repository, $storage);
            $mapping = new MediaMappingService($repository, $storage);
            $file = $this->input->upload('file');
            $input = in_array($method, ['POST', 'DELETE'], true) && ! $this->input->hasUploads() && ! str_contains(strtolower($this->input->contentType()), 'multipart/form-data')
                ? MediaInput::json($this->input) : $this->input->forms();
            MediaInput::scalars($query, ['id', 'mediaId', 'q', 'type', 'status', 'root', 'page', 'perPage', 'sort', 'direction', 'categoryId', 'seriesId', 'productId', 'fieldId', 'fieldScope', 'cursor']);
            MediaInput::scalars($input, ['id', 'mediaId', 'batchId', 'clientItemId', 'onExisting', 'expectedVersion', 'validationId', 'token', 'mode', 'reason', 'idempotencyKey', 'root', 'cursor', 'phase', 'keepDuplicate']);
            $id = (string) ($query['id'] ?? $input['id'] ?? '');
            if (in_array($action, ['download', 'preview'], true)) {
                $file = $library->readable($id, $action === 'preview');

                return $this->file($file, $action === 'preview');
            }
            $data = match ($action) {
                'capabilities' => ['maxBytes' => MediaStorageRegistry::maxUploadBytes(), 'extensions' => MediaStorageRegistry::extensions(), 'types' => ['image', 'pdf', 'glb'], 'permissions' => $identity['permissions'],
                    'roots' => array_keys($storage->roots()), 'atomicMappingLimit' => Config::get('app')['media_library']['atomic_mapping_limit'], 'purgeEnabled' => false, 'csrfToken' => $request->hasSession() ? $request->session()->token() : null],
                'list' => $library->list($query),
                'details' => $library->details($id, in_array('*', $identity['permissions'], true) || in_array('view_paths', $identity['permissions'], true)),
                'folders' => $library->folders(),
                'relationships' => $library->relationshipPage((string) ($query['mediaId'] ?? $id), (int) ($query['page'] ?? 1), (int) ($query['perPage'] ?? 100)),
                'targets' => $assignment->choices($query),
                'batches' => $method === 'GET' ? $batches->status($id, $actor, (int) ($query['cursor'] ?? 0)) : $batches->create($input, $actor),
                'upload' => $batches->upload((string) ($input['batchId'] ?? ''), (string) ($input['clientItemId'] ?? ''), $file ?? [], $actor, ($input['keepDuplicate'] ?? '') === '1'),
                'batch-cancel' => $batches->cancel((string) ($input['batchId'] ?? ''), (array) ($input['itemIds'] ?? []), $actor),
                'batch-reuse' => $batches->reuse((string) ($input['batchId'] ?? ''), (string) ($input['clientItemId'] ?? ''), (string) ($input['mediaId'] ?? ''), $actor),
                'attach' => $assignment->apply((array) ($input['target'] ?? []), (string) ($input['mediaId'] ?? ''), (string) ($input['onExisting'] ?? 'skip'), (string) ($input['expectedVersion'] ?? ''), $actor),
                'detach' => $assignment->apply((array) ($input['target'] ?? []), null, 'replace', (string) ($input['expectedVersion'] ?? ''), $actor),
                'mapping-validate' => $mapping->validate($file !== null ? $mapping->csv($file) : (array) ($input['rows'] ?? []), $actor, (string) ($input['idempotencyKey'] ?? $request->header('Idempotency-Key', ''))),
                'mapping-apply' => $mapping->apply((string) ($input['validationId'] ?? ''), (string) ($input['token'] ?? ''), (string) ($input['mode'] ?? 'atomic'), (int) ($input['cursor'] ?? 0), $actor),
                'mapping-rollback' => $mapping->rollback((string) ($input['batchId'] ?? ''), $actor),
                'index' => $this->index($repository, $storage, $input, $actor),
                'asset','restore','purge' => $library->lifecycle($id, (int) ($input['expectedVersion'] ?? 0), $action === 'asset' ? 'trash' : $action, $actor, (string) ($input['reason'] ?? '')),
            };

            return $this->json(['success' => true, 'data' => $data, 'correlationId' => $correlationId], $action === 'upload' && ($data['status'] ?? '') === 'ready' ? 201 : 200);
        } catch (CatalogApiException $error) {
            return $this->json(['error' => ['code' => $error->getErrorCode(), 'message' => $error->getMessage(), 'details' => $error->getDetails(), 'correlationId' => $correlationId]], $error->getStatusCode(), $allow ?? null);
        } catch (Throwable $exception) {
            report($exception);

            // Do not disclose database messages, tokens or absolute filesystem paths.
            return $this->json(['error' => ['code' => 'MEDIA_INTERNAL_ERROR', 'message' => 'The media operation could not finish. Refresh its status before retrying.', 'correlationId' => $correlationId]], 500);
        }
    }

    private function index(MediaRepository $repository, MediaStorageRegistry $storage, array $input, string $actor): array
    {
        $result = (new MediaIndexService($repository, $storage))->scan(isset($input['root']) && $input['root'] !== '' ? (string) $input['root'] : null, max(0, (int) ($input['cursor'] ?? 0)), 100, (string) ($input['phase'] ?? 'disk'));
        $repository->audit($actor, 'index', null, ['root' => $input['root'] ?? null, 'cursor' => $input['cursor'] ?? 0, 'count' => count($result['items']), 'issues' => $result['issues']]);

        return $result;
    }

    private function json(array $payload, int $status, ?string $allow = null): Response
    {
        $headers = [
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Correlation-ID' => $payload['correlationId'] ?? $payload['error']['correlationId'],
        ];
        if ($allow !== null) {
            $headers['Allow'] = $allow;
        }

        return response()->json($payload, $status, $headers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function file(array $file, bool $preview): Response
    {
        $response = response()->file($file['path'], [
            'Content-Type' => $file['asset']['mime_type'],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "sandbox; default-src 'none'; style-src 'unsafe-inline'",
        ]);
        $response->setContentDisposition($preview ? 'inline' : 'attachment', MediaStorageRegistry::filename($file['asset']['stored_filename']));

        return $response;
    }
}
