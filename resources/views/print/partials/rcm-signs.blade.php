{{-- The signatures of an RCM sheet (print/rcm). $lines: the captions under the lines; $doctype: the
     tax document type line of the first page. The stamp is the company's (Settings > General). --}}
<div class="rcm-signs">
    <div class="names">
        <div><i>{{ pt('Confirmed for & on behalf of') }}</i><br><b>{{ mb_strtoupper((string) ($party->party_name ?? '')) }}</b></div>
        <div class="company"><br>{{ pt('For') }} <b>{{ mb_strtoupper((string) cfg('company_name')) }}</b>
            <div class="rcm-stamp"><img src="{{ stampurl('logo') }}" alt=""></div></div>
    </div>
    <div class="row">@foreach ($lines as $line)<div>{{ pt($line) }}</div>@endforeach</div>
    @if ($doctype ?? false)<div class="rcm-doctype">{{ pt('TAX DOCUMENT TYPE: REVERSE CHARGE (RCM) - GOLD & DIAMOND REGISTRANTS') }}</div>@endif
</div>
