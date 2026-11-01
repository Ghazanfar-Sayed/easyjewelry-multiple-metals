{{--
  assetsandliabilities.php: the legacy tables (Openings, Assets, Liabilities, Company Balance)
  and Capital, each with its own <tfoot> total. Plain tables like the legacy page,
  which used <table class="table table-bordered"> without any DataTables feature.
--}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    {{ $this->content }}

    @php($report = $this->report())

    @foreach ([
        ['Openings', 'openingrows', 'totalopenings'],
        ['Assets', 'assetrows', 'totalassets'],
        ['Liabilities', 'liabilityrows', 'totalliabilities'],
        ['Capital', 'capitalrows', 'totalcapital'],
    ] as [$heading, $rowsKey, $totalKey])
        <x-filament::section>
            <x-slot name="heading">{{ $heading }}</x-slot>

            <table class="ej-rt">
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>ID</th>
                        <th>Name</th>
                        <th class="num">Balance</th>
                        <th>View</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report[$rowsKey] as [$type, $id, $name, $balance, $url])
                        <tr>
                            <td><b>{{ $type }}</b></td>
                            <td><b>{{ $id }}</b></td>
                            <td>{{ $name }}</td>
                            <td class="num">{!! $balance !!}</td>
                            <td>
                                <x-filament::icon-button
                                    :href="$url"
                                    tag="a"
                                    icon="heroicon-o-eye"
                                    color="primary"
                                    label="View"
                                    class="ej-no-print"
                                />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="3"></th>
                        <th class="num">{!! $report[$totalKey] !!}</th>
                        <th></th>
                    </tr>
                </tfoot>
            </table>
        </x-filament::section>
    @endforeach

    <x-filament::section>
        <x-slot name="heading">Company Balance</x-slot>

        <table class="ej-rt">
            <thead>
                <tr>
                    <th>Type</th>
                    <th>ID</th>
                    <th>Name</th>
                    <th class="num">Balance</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['companyrows'] as [$type, $id, $name, $balance])
                    <tr @class(['ej-rt-total' => $name === 'Total'])>
                        <td><b>{{ $type }}</b></td>
                        <td><b>{{ $id }}</b></td>
                        <td>{{ $name }}</td>
                        <td class="num">{!! $balance !!}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-filament::section>
</x-filament-panels::page>
