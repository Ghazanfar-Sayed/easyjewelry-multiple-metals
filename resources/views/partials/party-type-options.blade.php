{{-- <option>s of the party types (tbl_party_type, App\Models\PartyType) for the classic party selects.
     data-notrn="1" marks a "No TRN" type (Retail): the modals clear and lock the TRN for it.
     @include('partials.party-type-options', ['selected' => id or null]) --}}
@foreach (\App\Models\PartyType::rows() as $partytype)
<option value="{{ $partytype->id }}" data-notrn="{{ (int) $partytype->no_trn }}" @selected((int) ($selected ?? 0) === (int) $partytype->id)>{{ $partytype->name }}</option>
@endforeach
