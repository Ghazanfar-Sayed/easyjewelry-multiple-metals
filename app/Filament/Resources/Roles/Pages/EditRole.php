<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\RoleResource;
use Filament\Resources\Pages\EditRecord;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /** "a.php,b.php" -> checkbox list; the special value "all" -> the All pages toggle. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $raw = trim((string) ($data['allowedurls'] ?? ''));

        $data['all_pages'] = $raw === RoleResource::ALL;
        $data['allowedurls'] = $data['all_pages'] ? [] : RoleResource::explodeUrls($raw);

        return $data;
    }

    /** Store the comma-separated string the legacy code and LegacyAccess read. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $all = (bool) ($this->data['all_pages'] ?? false);

        return [
            'allowedurls' => $all
                ? RoleResource::ALL
                : implode(',', array_values(array_unique(array_filter((array) ($data['allowedurls'] ?? []))))),
        ];
    }
}
