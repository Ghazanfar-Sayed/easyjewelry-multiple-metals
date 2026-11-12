{{-- Filament replacement for generalbac.php: the form (with its Save footer) is defined in App\Filament\Pages\BackupSettings::form(); the download / send-now buttons are header actions. --}}
<x-filament-panels::page>
    {{ $this->form }}

    {{-- FTA plan F20: the register of backups --}}
    {{ $this->table }}
</x-filament-panels::page>
