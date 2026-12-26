{{-- The top of an RCM sheet (print/rcm): company, title, the party box and the document box.
     $heading, $subheading, $copyLabel, $facts (label => value); $party / $branch from the page. --}}
@use('App\Support\Countries')
@use('App\Support\Emirates')
@php
    $address = trim((string) cfg('company_address')) !== '' ? cfg('company_address') : ($branch->address ?? '');
    $contacts = array_filter([
        ($phones = array_filter([trim((string) ($branch->landline_number ?? '')), trim((string) ($branch->mobile_number ?? ''))])) ? pt('Tel').': '.implode(' / ', $phones) : null,
        trim((string) ($branch->email ?? '')) !== '' ? pt('Email').': '.trim((string) $branch->email) : null,
    ]);
    $emirate = mb_strtoupper((string) Emirates::name(Emirates::forBranch((int) ($branch->id ?? 0))));
    $uae = Countries::isUae($party->country ?? null);
    $place = array_filter([trim((string) ($party->city ?? '')), $uae ? (string) Emirates::name($party->emirate ?? '') : '', $uae ? 'UAE' : (string) Countries::name(Countries::normalize($party->country ?? ''))]);
@endphp
<div class="rcm-company">
    <div class="name">{{ cfg('company_name') }}</div>
    @if (trim((string) $address) !== '')<div>{!! nl2br(e($address)) !!}</div>@endif
    @if ($contacts !== [])<div>{{ implode(', ', $contacts) }}</div>@endif
    <b>@if (trim((string) cfg('trn')) !== ''){{ pt('TRN') }}: {{ cfg('trn') }}{{ $emirate !== '' ? ', ' : '' }}@endif{{ $emirate }}</b>
</div>
<h1 class="rcm-title"><span>{{ pt($heading) }}</span></h1>
<div class="rcm-subtitle"><div></div><div class="mid">{{ $subheading }}</div><div class="copy">{{ pt($copyLabel) }}</div></div>

<div class="rcm-blocks">
    <div class="rcm-box rcm-party">
        <div class="strong">{{ mb_strtoupper((string) ($party->party_name ?? '')) }}</div>
        <div>{{ $party->address ?? '' }}</div>
        <div>{{ implode(', ', array_unique($place)) }}</div>
        <div>{{ pt('Tel') }}: {{ $party->contact_number ?? '' }}</div>
        <div>{{ pt('Email') }}: {{ $party->email ?? '' }}</div>
        <div class="strong">{{ $uae ? pt('TRN') : pt('Tax No.') }}: {{ $party->trn ?? '' }}</div>
    </div>
    <div class="rcm-box rcm-doc">
        <table>
            @foreach ($facts as $label => $value)
            <tr><th>{{ pt($label) }}</th><td>{{ $value }}</td></tr>
            @endforeach
        </table>
    </div>
</div>
