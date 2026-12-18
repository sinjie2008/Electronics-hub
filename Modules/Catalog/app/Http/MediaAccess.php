<?php

declare(strict_types=1);

namespace Modules\Catalog\Http;

use Illuminate\Support\Facades\Gate;

final class MediaAccess
{
    /** @return array{actor:string,permissions:list<string>} */
    public static function requirePermission(string $permission): array
    {
        $request = request();
        $user = $request->user($request->route('catalog_guard', 'web'));
        if ($user === null || ! $user->is_active || ! Gate::forUser($user)->allows('catalog.view')) {
            throw new CatalogApiException('FORBIDDEN', 'You do not have permission for this operation.', 403);
        }
        if ($permission === 'templates' && Gate::forUser($user)->denies('catalog.templates')) {
            throw new CatalogApiException('FORBIDDEN', 'You do not have permission for this operation.', 403);
        }
        $permissions = ['view'];
        if (Gate::forUser($user)->allows('catalog.manage')) {
            $permissions = ['*'];
        }
        if (! in_array('*', $permissions, true) && ! in_array($permission, $permissions, true)) {
            throw new CatalogApiException('FORBIDDEN', 'You do not have permission for this operation.', 403);
        }

        return ['actor' => (string) $user->getAuthIdentifier(), 'permissions' => $permissions];
    }

    public static function actor(): string
    {
        return self::requirePermission('view')['actor'];
    }
}
