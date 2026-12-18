<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Catalog\Http\CatalogApiException;
use Modules\Catalog\Http\CorrelationId;
use Modules\Catalog\Http\HttpResponder;
use Modules\Catalog\Services\PublicProductApiService;
use Throwable;

/** GET-only browser entrypoint for the live public product API. */
final class PublicProductApiController
{
    public function run(Request $request, PublicProductApiService $api, HttpResponder $out): Response
    {
        $out->setCorrelationId(CorrelationId::fromRequest($request));
        try {
            if ($request->getRealMethod() !== 'GET') {
                throw new CatalogApiException('METHOD_NOT_ALLOWED', 'Only GET is supported.', 405);
            }
            // Whitespace and empty entries matter for exact part IDs. Keep query strings intact.
            parse_str((string) $request->server->get('QUERY_STRING', ''), $query);
            $route = $this->route($request, $query);
            $data = match (true) {
                $route === '' => $api->root(),
                $route === 'health' => $api->health(),
                $route === 'tree' => $api->tree(),
                $route === 'search' && array_key_exists('part_ids', $query) => $api->searchPartIds($query['part_ids']),
                $route === 'search' => $api->search(is_array($query['q'] ?? null) ? 'Array' : (string) ($query['q'] ?? '')),
                $route === 'catalog/landing' => $api->landing(),
                str_starts_with($route, 'resolve/') => $api->resolve(substr($route, 8)),
                str_starts_with($route, 'categories/') => $this->category($api, substr($route, 11), $query),
                str_starts_with($route, 'series/') => $this->series($api, substr($route, 7), $query),
                default => throw new CatalogApiException('NOT_FOUND', 'API route not found.', 404),
            };
            $response = $out->sendJson(['success' => true, 'data' => $data]);
        } catch (CatalogApiException $e) {
            $response = $out->sendError($e->getErrorCode(), $e->getMessage(), $e->getStatusCode(), $e->getDetails());
        } catch (Throwable $e) {
            report($e);
            $response = $out->sendError('INTERNAL_ERROR', 'The public product API is unavailable. Check the existing database connection and tables.', 500);
        }
        if ($response->getStatusCode() === 405) {
            $response->headers->set('Allow', 'GET');
        }

        return $response->withHeaders(['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function category(PublicProductApiService $api, string $path, array $query): array
    {
        if (! str_ends_with($path, '/summaries')) {
            return $api->category($path);
        }
        // Preserve a canonical category path which happens to end in "summaries".
        try {
            return $api->category($path);
        } catch (CatalogApiException $error) {
            if ($error->getStatusCode() !== 404) {
                throw $error;
            }
        }

        return $api->categorySummaries(substr($path, 0, -strlen('/summaries')), $query);
    }

    private function series(PublicProductApiService $api, string $path, array $query): array
    {
        $path = trim($path, '/');
        try {
            return $api->series($path);
        } catch (CatalogApiException $e) {
            if ($e->getStatusCode() !== 404) {
                throw $e;
            }
        }
        if (str_ends_with($path, '/summary')) {
            return $api->seriesSummary(substr($path, 0, -strlen('/summary')));
        }
        foreach (['fields', 'parts', 'facets'] as $sub) {
            $suffix = '/'.$sub;
            if (str_ends_with($path, $suffix)) {
                $seriesPath = substr($path, 0, -strlen($suffix));

                return match ($sub) {
                    'fields' => $api->fields($seriesPath),
                    'parts' => $api->parts($seriesPath, $query),
                    'facets' => $api->facets($seriesPath),
                };
            }
        }
        throw new CatalogApiException('SERIES_NOT_FOUND', 'Public series not found.', 404);
    }

    private function route(Request $request, array $query): string
    {
        if (isset($query['route'])) {
            return is_string($query['route']) ? trim($query['route'], '/') : 'invalid';
        }
        $path = $request->getPathInfo();
        if (preg_match('/%(?![0-9a-f]{2})/i', $path) === 1) {
            throw new CatalogApiException('INVALID_PATH', 'Invalid path encoding.', 422);
        }
        $path = trim(substr(trim($path, '/'), strlen('api')), '/');
        if ($path === 'index.php') {
            return '';
        }
        if (str_starts_with($path, 'index.php/')) {
            $path = substr($path, 10);
        }

        return trim(rawurldecode($path), '/');
    }
}
