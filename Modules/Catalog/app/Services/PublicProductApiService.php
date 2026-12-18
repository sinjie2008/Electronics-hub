<?php

declare(strict_types=1);

namespace Modules\Catalog\Services;

use Illuminate\Database\Connection;
use Modules\Catalog\Http\CatalogApiException;
use Modules\Catalog\Repositories\CatalogRepository;
use Modules\Catalog\Repositories\ProductSeriesSummaryRepository;

/** Read-only adapter over the existing Product Catalog Manager tables. */
final class PublicProductApiService
{
    private ?array $nodes = null;

    private array $paths = [];

    private array $children = [];

    private array $partCounts = [];

    private ?PublicCatalogMediaResolver $mediaResolver = null;

    private CatalogRepository $catalog;

    public function __construct(private Connection $db)
    {
        $this->catalog = new CatalogRepository($db);
    }

    public function root(): array
    {
        return [
            'name' => 'Public Product API',
            'sourceOfTruth' => 'existing Product Catalog Manager MySQL database',
            'readOnly' => true,
            'requiresMigration' => false,
            'requiresImport' => false,
            'requiresManualSync' => false,
            'endpointCount' => 13,
            'endpoints' => ['/api/', '/api/health', '/api/tree', '/api/resolve/{path}', '/api/categories/{path}', '/api/series/{path}', '/api/series/{path}/fields', '/api/series/{path}/parts', '/api/series/{path}/facets', '/api/search?q={keyword}', '/api/series/{path}/summary', '/api/categories/{path}/summaries', '/api/catalog/landing'],
            'tree' => $this->tree(),
        ];
    }

    public function health(): array
    {
        $this->db->selectOne('SELECT 1');

        return ['status' => 'ok', 'database' => 'connected', 'writeOperations' => false];
    }

    public function landing(): array
    {
        return (new ProductsLandingContentService($this->db))->landing();
    }

    public function tree(): array
    {
        $this->load();
        $out = [];
        $this->loadPartCounts($this->seriesIds(array_keys($this->nodes)));
        foreach ($this->children[0] ?? [] as $id) {
            $out[] = $this->treeNode($id);
        }

        return $out;
    }

    public function resolve(string $path): array
    {
        $node = $this->node($path);

        return ['resource' => $this->resource($node), 'breadcrumb' => $this->breadcrumb((int) $node['id'])];
    }

    public function category(string $path): array
    {
        $node = $this->node($path);
        if ($node['type'] !== 'category') {
            throw new CatalogApiException('CATEGORY_NOT_FOUND', 'Public category not found.', 404);
        }
        $items = [];
        $childIds = $this->children[(int) $node['id']] ?? [];
        $this->loadPartCounts($this->seriesIds($childIds));
        foreach ($childIds as $id) {
            $child = $this->resource($this->nodes[$id]);
            if ($child['type'] === 'series') {
                $child['partCount'] = $this->countParts($id);
            }
            $items[] = $child;
        }
        $content = $this->categoryContent((int) $node['id']);
        $imageFields = array_filter(CatalogCsvCategoryColumns::definitions(), static fn (array $field): bool => $field[1] === 'image');
        $media = $this->publicMedia(array_intersect_key($content, $imageFields), true);
        $mobileHeroId = $content['category_hero_mobile_image_media_id'] ?? null;
        $media += $this->mediaResolver()->legacyUrls([
            'category_hero_mobile_image_media_id' => $mobileHeroId,
        ], true);
        unset($content['category_hero_mobile_image_media_id']);

        return ['resource' => $this->resource($node), 'breadcrumb' => $this->breadcrumb((int) $node['id']), 'children' => $items,
            'content' => $content, 'media' => $media];
    }

    public function series(string $path): array
    {
        $node = $this->seriesNode($path);
        $id = (int) $node['id'];
        $metadata = $this->metadata($id);
        $fileFields = array_filter($metadata, static fn (array $field): bool => $field['type'] === 'file');
        $mediaDetails = $this->mediaResolver()->registeredMediaDetails(array_column($fileFields, 'value', 'key'));

        return ['resource' => $this->resource($node), 'breadcrumb' => $this->breadcrumb($id), 'metadata' => $metadata, 'fields' => $this->fieldsById($id),
            'partCount' => $this->countParts($id), 'media' => $this->publicMedia(array_column($fileFields, 'value', 'key')),
            'mediaDetails' => $mediaDetails];
    }

    public function seriesSummary(string $path): array
    {
        $node = $this->seriesNode($path);
        $parent = $this->nodes[$node['parent_id']] ?? null;
        $group = $parent === null
            ? ['category' => null, 'series' => [$this->resource($node)]]
            : $this->summaryGroup($parent);
        $summary = $this->summarize([$group], [$node['id']])[0]['series'][0];
        $summary['specificationSummary'] = SeriesSpecificationSummary::items($summary, $this->metadata((int) $node['id']));

        return $summary;
    }

    public function categorySummaries(string $path, array $query): array
    {
        $node = $this->node($path);
        if ($node['type'] !== 'category') {
            throw new CatalogApiException('CATEGORY_NOT_FOUND', 'Public category not found.', 404);
        }
        $perPage = min(300, $this->positiveInteger($query, 'per_page', 300));
        $groups = $this->summaryGroups($node);
        $ids = [];
        foreach ($groups as $group) {
            array_push($ids, ...array_column($group['series'], 'id'));
        }
        $total = count($ids);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($lastPage, $this->positiveInteger($query, 'page', 1));
        $selected = array_slice($ids, ($page - 1) * $perPage, $perPage);

        return [
            'category' => $this->resource($node),
            'groups' => $selected === [] ? [] : $this->summarize($groups, $selected),
            'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => $lastPage],
        ];
    }

    private function positiveInteger(array $query, string $key, int $default): int
    {
        if (! array_key_exists($key, $query)) {
            return $default;
        }
        $value = $query[$key];
        if ((! is_int($value) && ! is_string($value)) || ! ctype_digit((string) $value) || (int) $value < 1) {
            throw new CatalogApiException('INVALID_QUERY', "$key must be a positive integer.", 422, ['field' => $key]);
        }

        return (int) $value;
    }

    private function summaryGroups(array $category): array
    {
        $group = $this->summaryGroup($category);
        $groups = $group['series'] === [] ? [] : [$group];
        foreach ($this->children[$category['id']] ?? [] as $childId) {
            if ($this->nodes[$childId]['type'] === 'category') {
                array_push($groups, ...$this->summaryGroups($this->nodes[$childId]));
            }
        }

        return $groups;
    }

    private function summaryGroup(array $category): array
    {
        $ids = $this->seriesIds($this->children[$category['id']] ?? []);

        return [
            'category' => $this->resource($category),
            'series' => array_map(fn (int $id): array => $this->resource($this->nodes[$id]), $ids),
        ];
    }

    private function summarize(array $groups, array $seriesIds): array
    {
        $selected = array_fill_keys($seriesIds, true);
        $groups = array_values(array_filter(
            $groups,
            static fn (array $group): bool => array_intersect_key(array_column($group['series'], 'id', 'id'), $selected) !== []
        ));
        $summaries = (new ProductSeriesSummaryService($this->db))->summarize($groups, $seriesIds);
        $media = $this->mediaResolver()->seriesSummaries($seriesIds);
        foreach ($summaries as &$group) {
            foreach ($group['series'] as &$series) {
                $series += $media[$series['series']['id']];
            }
            unset($series);
        }
        unset($group);

        return $summaries;
    }

    public function fields(string $path): array
    {
        return $this->fieldsById((int) $this->seriesNode($path)['id']);
    }

    public function parts(string $path, array $query): array
    {
        $node = $this->seriesNode($path);
        $seriesId = (int) $node['id'];
        $fields = $this->fieldsById($seriesId);
        $map = [];
        foreach ($fields as $field) {
            $map[$field['key']] = $field;
        }
        $rows = $this->catalog->publicPartRows($seriesId, $map);
        $search = trim((string) ($query['search'] ?? ''));
        $filters = $query['filter'] ?? [];
        if ($filters && ! is_array($filters)) {
            throw new CatalogApiException('INVALID_QUERY', 'filter must be an array.', 422);
        }
        foreach (array_keys((array) $filters) as $key) {
            if (! isset($map[$key])) {
                throw new CatalogApiException('INVALID_QUERY', 'Unknown filter field.', 422, ['field' => $key]);
            }
        }
        $rows = array_values(array_filter($rows, static function (array $row) use ($search, $filters): bool {
            if ($search !== '' && stripos(json_encode($row, JSON_UNESCAPED_UNICODE) ?: '', $search) === false) {
                return false;
            }
            foreach ((array) $filters as $key => $want) {
                $actual = $row['values'][$key] ?? null;
                $want = is_array($want) ? $want : [$want];
                $ok = false;
                foreach ($want as $value) {
                    if (strcasecmp((string) $actual, (string) $value) === 0) {
                        $ok = true;
                        break;
                    }
                }
                if (! $ok) {
                    return false;
                }
            }

            return true;
        }));
        $sort = (string) ($query['sort'] ?? 'sku');
        $direction = strtolower((string) ($query['direction'] ?? 'asc'));
        if (! in_array($sort, ['id', 'sku', 'name'], true) && ! isset($map[$sort])) {
            throw new CatalogApiException('INVALID_QUERY', 'Unknown sort field.', 422);
        }
        if (! in_array($direction, ['asc', 'desc'], true)) {
            throw new CatalogApiException('INVALID_QUERY', 'direction must be asc or desc.', 422);
        }
        usort($rows, static function (array $a, array $b) use ($sort, $direction): int {
            $left = $a[$sort] ?? $a['values'][$sort] ?? '';
            $right = $b[$sort] ?? $b['values'][$sort] ?? '';
            $comparison = strnatcasecmp((string) $left, (string) $right);
            if (! $comparison) {
                $comparison = $a['id'] <=> $b['id'];
            }

            return $direction === 'desc' ? -$comparison : $comparison;
        });
        $page = max(1, (int) ($query['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($query['per_page'] ?? 25)));
        $total = count($rows);
        $last = max(1, (int) ceil($total / $perPage));
        $page = min($page, $last);
        $offset = ($page - 1) * $perPage;
        $fileFields = array_filter($map, static fn (array $field): bool => $field['type'] === 'file');
        $parts = array_slice($rows, $offset, $perPage);
        $mediaDetails = $this->mediaResolver()->productMediaDetails($parts, array_keys($fileFields))['details'];
        foreach ($parts as &$part) {
            $media = $this->publicMedia(array_intersect_key($part['values'], $fileFields));
            if ($media !== []) {
                $part['media'] = $media;
            }
            $details = $mediaDetails[$part['id']] ?? [];
            if ($details !== []) {
                $part['mediaDetails'] = $details;
            }
        }
        unset($part);

        return ['series' => $this->resource($node), 'fields' => $fields, 'parts' => $parts, 'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => $last]];
    }

    public function facets(string $path): array
    {
        $node = $this->seriesNode($path);
        $fields = $this->fieldsById((int) $node['id']);
        $map = [];
        foreach ($fields as $field) {
            $map[$field['key']] = $field;
        }
        $rows = $this->catalog->publicPartRows((int) $node['id'], $map);
        $out = [];
        $fileKeys = array_values(array_map(
            static fn (array $field): string => (string) $field['key'],
            array_filter($fields, static fn (array $field): bool => $field['type'] === 'file')
        ));
        $validPdfCounts = $fileKeys === []
            ? []
            : $this->mediaResolver()->productMediaDetails($rows, $fileKeys)['validPdfCounts'];
        foreach ($fields as $field) {
            $counts = [];
            foreach ($rows as $row) {
                $value = $row['values'][$field['key']] ?? null;
                if ($value === null || $value === '') {
                    continue;
                }
                $counts[(string) $value] = ($counts[(string) $value] ?? 0) + 1;
            }
            ksort($counts, SORT_NATURAL | SORT_FLAG_CASE);
            $values = [];
            foreach ($counts as $value => $count) {
                $values[] = ['value' => $value, 'count' => $count];
            }
            $facet = ['key' => $field['key'], 'label' => $field['label'], 'type' => $field['type'], 'values' => $values];
            if ($field['type'] === 'file') {
                $facet['validPdfCount'] = $validPdfCounts[$field['key']] ?? 0;
            }
            $out[] = $facet;
        }

        return ['series' => $this->resource($node), 'totalParts' => count($rows), 'facets' => $out];
    }

    public function search(string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            return ['query' => '', 'nodes' => [], 'parts' => []];
        }
        $this->load();
        $nodes = [];
        foreach ($this->nodes as $node) {
            if (stripos($node['name'], $query) !== false) {
                $nodes[] = $this->resource($node);
            }
        }
        $parts = [];
        foreach ($this->catalog->publicSearch($query) as $part) {
            $series = $this->nodes[(int) $part['series_id']] ?? null;
            if ($series !== null) {
                $parts[] = $this->searchResult($part, $series);
            }
        }

        return ['query' => $query, 'nodes' => $nodes, 'parts' => $parts];
    }

    /** Resolve selected part identities independently of keyword ranking and SKU spelling. */
    public function searchPartIds(mixed $requestedIds): array
    {
        if (! is_array($requestedIds) || ! array_is_list($requestedIds)
            || $requestedIds === [] || count($requestedIds) > 100) {
            throw new CatalogApiException('INVALID_QUERY', 'Provide between 1 and 100 part IDs.', 422);
        }

        $ids = [];
        foreach ($requestedIds as $value) {
            $id = is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value)
                ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false;
            if ($id === false) {
                throw new CatalogApiException('INVALID_QUERY', 'Part IDs must be positive integers.', 422);
            }
            $ids[$id] = $id;
        }

        $this->load();
        $found = [];
        foreach ($this->catalog->publicPartsById(array_values($ids)) as $part) {
            $series = $this->nodes[(int) $part['series_id']] ?? null;
            if ($series === null || $series['type'] !== 'series') {
                continue;
            }
            $found[(int) $part['id']] = $this->searchResult($part, $series);
        }

        $parts = [];
        foreach ($ids as $id) {
            if (isset($found[$id])) {
                $parts[] = $found[$id];
            }
        }

        return ['query' => '', 'nodes' => [], 'parts' => $parts];
    }

    private function searchResult(array $part, array $series): array
    {
        return ['id' => (int) $part['id'], 'sku' => $part['sku'], 'name' => $part['name'], 'description' => $part['description'], 'series' => $this->resource($series)];
    }

    private function load(): void
    {
        if ($this->nodes !== null) {
            return;
        }
        $rows = [];
        $children = [];
        foreach ($this->catalog->publicNodes() as $node) {
            $id = (int) $node['id'];
            $parentId = (int) $node['parent_id'];
            $node['id'] = $id;
            $node['parent_id'] = $parentId ?: null;
            $node['display_order'] = (int) $node['display_order'];
            $node['slug'] = $this->slug($node['name']);
            $rows[$id] = $node;
            $children[$parentId][] = $id;
        }
        foreach ($children as $ids) {
            $counts = [];
            $reserved = [];
            foreach ($ids as $id) {
                $slug = $rows[$id]['slug'];
                $counts[$slug] = ($counts[$slug] ?? 0) + 1;
                $reserved[$slug] = true;
            }
            foreach ($ids as $id) {
                $slug = $rows[$id]['slug'];
                if ($counts[$slug] <= 1) {
                    continue;
                }
                $slug .= '-'.$id;
                while (isset($reserved[$slug])) {
                    $slug .= '-'.$id;
                }
                $rows[$id]['slug'] = $slug;
                $reserved[$slug] = true;
            }
        }
        $paths = [];
        $path = function (int $id, array $seen = []) use (&$path, &$rows, &$paths): string {
            if (isset($paths[$id])) {
                return $paths[$id];
            }
            if (isset($seen[$id])) {
                throw new CatalogApiException('INVALID_HIERARCHY', 'Catalog hierarchy contains a cycle.', 500);
            }
            $seen[$id] = true;
            $parentId = $rows[$id]['parent_id'];

            return $paths[$id] = ($parentId && isset($rows[$parentId]) ? $path($parentId, $seen).'/' : '').$rows[$id]['slug'];
        };
        foreach (array_keys($rows) as $id) {
            $rows[$id]['path'] = $path($id);
            $this->paths[$rows[$id]['path']] = $id;
        }
        $this->nodes = $rows;
        $this->children = $children;
    }

    private function treeNode(int $id): array
    {
        $node = $this->resource($this->nodes[$id]);
        $node['children'] = [];
        foreach ($this->children[$id] ?? [] as $childId) {
            $node['children'][] = $this->treeNode($childId);
        }
        if ($node['type'] === 'series') {
            $node['partCount'] = $this->countParts($id);
        }

        return $node;
    }

    private function node(string $path): array
    {
        $this->load();
        $path = trim(rawurldecode($path), '/');
        if ($path === '' || str_contains($path, '..')) {
            throw new CatalogApiException('INVALID_PATH', 'A valid catalog path is required.', 422);
        }
        $id = $this->paths[$path] ?? null;
        if (! $id) {
            throw new CatalogApiException('NOT_FOUND', 'Public catalog path not found.', 404, ['path' => $path]);
        }

        return $this->nodes[$id];
    }

    private function categoryContent(int $id): array
    {
        if (! $this->db->getSchemaBuilder()->hasTable('category_content')) {
            return [];
        }
        $allowed = array_keys(CatalogCsvCategoryColumns::definitions());
        $allowed[] = 'category_hero_mobile_image_media_id';

        return $this->db->table('category_content')->where('category_id', $id)->whereIn('field_key', $allowed)->pluck('value', 'field_key')->all();
    }

    /** @return array<string, string> */
    private function publicMedia(array $values, bool $byId = false): array
    {
        return $this->mediaResolver()->legacyUrls($values, $byId);
    }

    private function mediaResolver(): PublicCatalogMediaResolver
    {
        return $this->mediaResolver ??= new PublicCatalogMediaResolver($this->db);
    }

    private function seriesNode(string $path): array
    {
        $node = $this->node($path);
        if ($node['type'] !== 'series') {
            throw new CatalogApiException('SERIES_NOT_FOUND', 'Public series not found.', 404);
        }

        return $node;
    }

    private function resource(array $node): array
    {
        return ['id' => (int) $node['id'], 'parentId' => $node['parent_id'] === null ? null : (int) $node['parent_id'], 'name' => $node['name'], 'type' => $node['type'], 'slug' => $node['slug'], 'path' => $node['path'], 'displayOrder' => (int) $node['display_order']];
    }

    private function breadcrumb(int $id): array
    {
        $this->load();
        $breadcrumb = [];
        $seen = [];
        while (isset($this->nodes[$id]) && ! isset($seen[$id])) {
            $seen[$id] = 1;
            array_unshift($breadcrumb, $this->resource($this->nodes[$id]));
            $parentId = $this->nodes[$id]['parent_id'];
            if ($parentId === null) {
                break;
            }
            $id = (int) $parentId;
        }

        return $breadcrumb;
    }

    private function seriesIds(array $ids): array
    {
        return array_values(array_filter($ids, fn (int $id): bool => $this->nodes[$id]['type'] === 'series'));
    }

    private function loadPartCounts(array $seriesIds): void
    {
        $requested = array_diff_key(array_fill_keys($seriesIds, 0), $this->partCounts);
        if ($requested !== []) {
            $counts = (new ProductSeriesSummaryRepository($this->db))->partCounts(array_keys($requested));
            $this->partCounts += $counts + $requested;
        }
    }

    private function countParts(int $seriesId): int
    {
        $this->loadPartCounts([$seriesId]);

        return $this->partCounts[$seriesId];
    }

    private function fieldsById(int $seriesId): array
    {
        return array_map(static fn (array $field): array => [
            'id' => (int) $field['id'], 'key' => $field['field_key'], 'label' => $field['label'], 'type' => $field['field_type'],
            'defaultValue' => $field['default_value'], 'sortOrder' => (int) $field['sort_order'], 'required' => (int) $field['is_required'] === 1,
        ], $this->catalog->publicProductFields($seriesId));
    }

    private function metadata(int $seriesId): array
    {
        return array_map(static fn (array $field): array => [
            'key' => $field['field_key'], 'label' => $field['label'], 'type' => $field['field_type'],
            'value' => $field['value'] ?? $field['default_value'], 'sortOrder' => (int) $field['sort_order'],
        ], $this->catalog->publicMetadata($seriesId));
    }

    private function slug(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^\pL\pN]+/u', '-', $value) ?? '';
        $value = trim($value, '-');

        return $value !== '' ? $value : 'item';
    }
}
