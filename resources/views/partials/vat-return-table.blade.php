{{--
    FTA plan F12: the VAT 201 return table, shared by the panel (filament/pages/reports/vat-return) and
    the classic page (pages/vatreturn) so both show the same boxes.

    Expects:
      $return    App\Services\VatReturnService::compute() (or a filed return's frozen boxes)
      $editable  the hand-entered boxes (2, 7) and the adjustments are inputs
      $input     fn (string $name, float $value): string — the attributes of an input for "boxes.2.amount" /
                 "adjustments.1a" (wire:model in the panel, a form name on the classic page)
      $open      fn (string $box): ?string — the attributes that open a box's lines (null: no link)
      $money     fn (float $value): string
--}}
@php($boxes = $return['boxes'])
@php($labels = \App\Services\VatReturnService::BOXES)
@php($manualBoxes = \App\Services\VatReturnService::MANUAL)
<table class="vat-return-table" style="width:100%;border-collapse:collapse">
    <thead>
        <tr>
            <th style="text-align:start;padding:6px;border-bottom:2px solid #999">{{ __('Box') }}</th>
            <th style="text-align:start;padding:6px;border-bottom:2px solid #999">{{ __('Description') }}</th>
            <th style="text-align:end;padding:6px;border-bottom:2px solid #999">{{ __('Amount (AED)') }}</th>
            <th style="text-align:end;padding:6px;border-bottom:2px solid #999">{{ __('VAT Amount (AED)') }}</th>
            <th style="text-align:end;padding:6px;border-bottom:2px solid #999">{{ __('Adjustment (AED)') }}</th>
        </tr>
    </thead>
    <tbody>
        <tr><td colspan="5" style="padding:8px 6px 4px;font-weight:bold">{{ __('VAT on sales and all other outputs') }}</td></tr>
        @foreach ($labels as $box => [$label, $hasAmount, $hasVat])
            @if ($box === '9')
                <tr><td colspan="5" style="padding:12px 6px 4px;font-weight:bold">{{ __('VAT on expenses and all other inputs') }}</td></tr>
            @endif
            @php($total = in_array($box, ['8', '11'], true))
            @php($link = $total ? null : $open($box))
            <tr style="border-bottom:1px solid #ddd;{{ $total ? 'font-weight:bold;background:rgba(127,127,127,.08)' : '' }}">
                <td style="padding:5px 6px;white-space:nowrap">
                    @if ($link)<a {!! $link !!} style="cursor:pointer;text-decoration:underline">{{ $box }}</a>@else{{ $box }}@endif
                </td>
                <td style="padding:5px 6px">{{ $label }}</td>
                @foreach (['amount' => $hasAmount, 'vat' => $hasVat] as $column => $shown)
                    <td style="padding:5px 6px;text-align:end;white-space:nowrap">
                        @if (! $shown)
                            <span style="opacity:.5">N/A</span>
                        @elseif ($editable && in_array($box, $manualBoxes, true))
                            <input type="number" step="0.01" {!! $input("boxes.{$box}.{$column}", (float) $boxes[$box][$column]) !!}
                                   style="width:9em;text-align:end" title="{{ __('Entered by hand') }}">
                        @else
                            {{ $money($boxes[$box][$column]) }}
                        @endif
                    </td>
                @endforeach
                <td style="padding:5px 6px;text-align:end;white-space:nowrap">
                    @if ($editable && ! $total)
                        <input type="number" step="0.01" {!! $input("adjustments.{$box}", (float) $boxes[$box]['adjustment']) !!} style="width:8em;text-align:end">
                    @else
                        {{ $money($boxes[$box]['adjustment']) }}
                    @endif
                </td>
            </tr>
        @endforeach
        <tr><td colspan="5" style="padding:12px 6px 4px;font-weight:bold">{{ __('Net VAT due') }}</td></tr>
        <tr style="border-bottom:1px solid #ddd"><td style="padding:5px 6px">12</td><td style="padding:5px 6px">{{ __('Total value of due tax for the period') }}</td><td></td><td style="padding:5px 6px;text-align:end">{{ $money($return['due']) }}</td><td></td></tr>
        <tr style="border-bottom:1px solid #ddd"><td style="padding:5px 6px">13</td><td style="padding:5px 6px">{{ __('Total value of recoverable tax for the period') }}</td><td></td><td style="padding:5px 6px;text-align:end">{{ $money($return['recoverable']) }}</td><td></td></tr>
        <tr style="font-weight:bold"><td style="padding:5px 6px">14</td><td style="padding:5px 6px">{{ $return['net'] < 0 ? __('Net VAT refundable for the period') : __('Payable tax for the period') }}</td><td></td><td style="padding:5px 6px;text-align:end">{{ $money($return['net']) }}</td><td></td></tr>
    </tbody>
</table>
