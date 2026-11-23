{{-- App\Filament\Pages\AccountCodes (FTA plan R1.4): the system account numbers and "Number accounts". Classic: pages/accountcodes. --}}
<x-filament-panels::page>
    <style>
        .ej-codes { width: 100%; border-collapse: collapse; font-size: .9rem; }
        .ej-codes th, .ej-codes td { border-bottom: 1px solid rgba(127, 127, 127, .25); padding: .4rem .5rem; text-align: start; vertical-align: middle; }
        .ej-codes th { font-weight: 600; }
        .ej-codes input[type=text] { width: 9rem; }
        .ej-codes .ej-muted { color: rgb(107 114 128); font-size: .8rem; }
    </style>

    <x-filament::section>
        <x-slot name="heading">Number accounts</x-slot>
        <x-slot name="description">
            QuickBooks style: 1xxx assets, 2xxx liabilities, 3xxx equity, 4xxx income, 5xxx cost of sales, 6xxx expenses.
            Suggest numbers for the accounts that have none, check them, then confirm. Nothing changes until you confirm, and an account that has a number keeps it.
        </x-slot>

        @if (! $this->canNumber())
            <p class="ej-muted">Read only: numbering accounts needs the right to edit accounts (Roles: "Accounts &amp; Sub Accounts", Edit).</p>
        @elseif ($suggestions === null)
            <x-filament::button wire:click="suggest" icon="heroicon-o-sparkles">Suggest numbers</x-filament::button>
        @elseif ($suggestions !== [])
            <table class="ej-codes">
                <thead><tr><th></th><th>Account</th><th>Type</th><th>Number</th></tr></thead>
                <tbody>
                    @foreach ($suggestions as $row)
                        <tr wire:key="s{{ $row['id'] }}">
                            <td><input type="checkbox" wire:model="ticked.{{ $row['id'] }}"></td>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['type'] }}</td>
                            <td><x-filament::input.wrapper><x-filament::input type="text" maxlength="20" wire:model="chosen.{{ $row['id'] }}" /></x-filament::input.wrapper></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div style="margin-top:1rem; display:flex; gap:.5rem">
                <x-filament::button wire:click="apply" icon="heroicon-o-check">Number the ticked accounts</x-filament::button>
                <x-filament::button wire:click="cancel" color="gray">Cancel</x-filament::button>
            </div>
        @else
            <p>Every account has a number.</p>
            <x-filament::button wire:click="cancel" color="gray" style="margin-top:.5rem">Back</x-filament::button>
        @endif
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">System accounts</x-slot>
        <x-slot name="description">
            The accounts no table holds: VAT Payable, the sales and purchase lines, Round Off, and one control account per party type (the partner parties: Shareholders).
            The Trial Balance, the General Ledger and the FTA Audit File use these numbers as the account IDs.@unless ($this->isAdmin()) Only an administrator can change them.@endunless
        </x-slot>

        <table class="ej-codes">
            <thead><tr><th>Account</th><th>Number</th><th>Default</th></tr></thead>
            <tbody>
                @foreach ($this->systemAccounts() as $key => $row)
                    <tr wire:key="y{{ $key }}">
                        <td>{{ $row['label'] }}</td>
                        <td>
                            @if ($this->isAdmin())
                                <x-filament::input.wrapper><x-filament::input type="text" maxlength="20" wire:model="system.{{ $this->wireKey($key) }}" /></x-filament::input.wrapper>
                            @else
                                <b>{{ $row['code'] }}</b>
                            @endif
                        </td>
                        <td class="ej-muted">{{ $row['default'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($this->isAdmin())
            <div style="margin-top:1rem; display:flex; gap:.5rem">
                <x-filament::button wire:click="saveSystem" icon="heroicon-o-check">Save</x-filament::button>
                <x-filament::button wire:click="defaults" color="gray">Back to the defaults</x-filament::button>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
