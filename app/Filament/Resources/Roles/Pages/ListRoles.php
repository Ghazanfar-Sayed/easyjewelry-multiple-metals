<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\RoleResource;
use Filament\Resources\Pages\ListRecords;

/** Roles cannot be created or deleted from the panel: the ids (1 admin, 2 salesman, 3 shopify) are hard-wired in the legacy code. */
class ListRoles extends ListRecords
{
    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
