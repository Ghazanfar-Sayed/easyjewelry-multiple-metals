{{-- The retail sheet's second page: the customer KYC record and declaration.

     Reproduced from resources/views/print/invoice.blade.php (the built-in sheet), which reads the
     same nine tbl_party fields both invoice controllers already pass as $rowparty. Printed when
     the template's "kyc" section is on - it is on in a fresh template, so a custom retail sheet
     keeps the legacy two-page document until the user says otherwise.

     Expects: $tpl, $rowparty, $rowbranch. --}}
@use('App\Support\PrintLocale')

@php
    $kycRows = [
        ['Name', $rowparty->party_name ?? ''],
        ['Contact', $rowparty->contact_number ?? ''],
        ['Email', $rowparty->email ?? ''],
        // Legacy prints the stored birthday as-is in English and through pdate() when right-to-left.
        ['Date of Birth', PrintLocale::rtl() && ($rowparty->birthday ?? '') != ''
            ? pdate($rowparty->birthday) : ($rowparty->birthday ?? '')],
        ['Place of Birth', $rowparty->placeofbirth ?? ''],
        ['Passport / ID #', $rowparty->pid ?? ''],
        ['Resedential Status', pt((string) ($rowparty->resedentialstatus ?? ''))],
        ['Address', $rowparty->address ?? ''],
        ['Source of Fund/Wealth', pt((string) ($rowparty->sourceoffund ?? ''))],
        ['Political Connection', pt((string) ($rowparty->politicalconnection ?? ''))],
        ['Employment Status', pt((string) ($rowparty->employmentstatus ?? ''))],
        ['Employment Details', $rowparty->employmentdetails ?? ''],
    ];
@endphp

<div class="tpl-page tpl-kyc-page">

    @include('print.template.partials.header', ['titleOverride' => pt('KYC')])

    <table class="tpl-table">
        @foreach ($kycRows as [$label, $value])
            <tr>
                <td class="tpl-label" style="width:25%">{{ pt($label) }}</td>
                <td class="tpl-start">{{ $value }}</td>
            </tr>
        @endforeach
    </table>

    <div style="text-align:center;margin-top:24px;line-height:1.8">
        <strong style="font-size:larger">{{ pt('Decleration') }}</strong><br>
        {{ pt('I hereby declare that the information given above is true and accurate and the date of writing.') }}
    </div>

    @include('print.template.partials.signatures')

    @include('print.template.partials.footer')

</div>
