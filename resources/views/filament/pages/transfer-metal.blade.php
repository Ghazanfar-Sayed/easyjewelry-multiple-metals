{{-- Filament replacement for modals/modaltransfermetal.php + modaltransfermetalmultiple.php: both forms are defined in App\Filament\Pages\TransferMetal. --}}
<x-filament-panels::page>
    {{ $this->transferForm }}

    {{ $this->multipleForm }}
</x-filament-panels::page>
