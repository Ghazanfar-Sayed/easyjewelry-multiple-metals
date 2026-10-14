<?php

namespace App\Filament\Resources\Reminders;

use App\Filament\Resources\Reminders\Pages\CreateReminder;
use App\Filament\Resources\Reminders\Pages\EditReminder;
use App\Filament\Resources\Reminders\Pages\ListReminders;
use App\Filament\Resources\Reminders\Schemas\ReminderForm;
use App\Filament\Resources\Reminders\Tables\RemindersTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\Reminder;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewreminders.php + modals/modaladdreminder.php, plus an
 * Edit page (date + memo) that the legacy app did not have (classic: modaleditreminder).
 */
class ReminderResource extends Resource
{
    use HasPermissions;

    /** Role permissions reminder.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'reminder';

    protected static ?string $model = Reminder::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Reminders';

    protected static ?string $modelLabel = 'reminder';

    protected static ?string $pluralModelLabel = 'Reminders';

    protected static ?string $navigationLabel = 'View Reminders';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'memo';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewreminders');
    }

    public static function form(Schema $schema): Schema
    {
        return ReminderForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RemindersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReminders::route('/'),
            'create' => CreateReminder::route('/create'),
            'edit' => EditReminder::route('/{record}/edit'),
        ];
    }
}
