<?php

namespace App\Filament\Resources\Support;

use App\Support\LegacyAccess;
use App\Support\Permissions;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Role permissions for a resource (App\Support\Permissions::RESOURCES). The using resource declares
 *
 *     protected static string $permission = 'invoice';
 *
 * and Filament's authorization (pages, View / Create / Edit / Delete actions, canEdit() ...) then
 * asks "invoice.view", "invoice.create", "invoice.edit", "invoice.delete" instead of a model policy.
 * The shared buttons of LegacyList, LegacyActions and DocumentViewActions (print, edit / view links,
 * delete) ask the same through ResourcePermission. Admins (role 1) pass every check.
 *
 * The resource's canAccess() (the legacy "may open viewinvoices.php" rule) is left as it is:
 * saving a role keeps allowedurls in line with its permissions.
 */
trait HasPermissions
{
    /** Filament ability -> permission action. */
    protected const PERMISSION_ACTIONS = [
        'viewAny' => 'view',
        'view' => 'view',
        'create' => 'create',
        'update' => 'edit',
        'replicate' => 'create',
        'reorder' => 'edit',
        'delete' => 'delete',
        'deleteAny' => 'delete',
        'forceDelete' => 'delete',
        'forceDeleteAny' => 'delete',
        'restore' => 'delete',
        'restoreAny' => 'delete',
    ];

    public static function permits(string $action): bool
    {
        return LegacyAccess::can(Permissions::key(static::$permission, $action));
    }

    public static function canPrint(): bool
    {
        return static::permits('print');
    }

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $ability = $action instanceof UnitEnum ? (string) ($action->value ?? $action->name) : $action;
        $mapped = self::PERMISSION_ACTIONS[$ability] ?? null;

        if ($mapped === null) {
            return parent::getAuthorizationResponse($action, $record);
        }

        return static::permits($mapped) ? Response::allow() : Response::deny();
    }
}
