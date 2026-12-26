{{-- "We have made the following entries in your account with us" of an RCM sheet (print/rcm).
     $rows: RcmPrint entries [credited, label, figure, words]. --}}
<div class="rcm-entries-title">{{ pt('We have made the following entries in your account with us') }}:</div>
<table class="rcm-entries">
    @foreach ($rows as $entry)
    <tr>
        <td>{{ mb_strtoupper(pt($entry['credited'] ? 'Credited' : 'Debited')) }} {{ $entry['label'] }} {{ $entry['figure'] }}</td>
        <td>{{ $entry['words'] }}</td>
    </tr>
    @endforeach
</table>
