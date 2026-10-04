<?php

namespace App\Filament\Resources\Support;

/**
 * Lets a shared action builder (print / edit / delete buttons) check the permission of the resource
 * it is shown in, without every call site naming the permission:
 *
 *     ->authorize(fn ($livewire) => ResourcePermission::allows($livewire, 'delete'))
 *
 * Pages outside a resource, or resources without HasPermissions, are not restricted (the button
 * keeps whatever visibility rule the call site gives it).
 */
class ResourcePermission
{
    public static function allows(mixed $livewire, string $action): bool
    {
        if (! is_object($livewire) || ! method_exists($livewire, 'getResource')) {
            return true;
        }

        $resource = $livewire::getResource();

        return method_exists($resource, 'permits') ? $resource::permits($action) : true;
    }
}
