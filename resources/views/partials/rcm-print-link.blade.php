{{-- PORT-ERA ADDITION: the RCM (reverse charge) print of a row of the Classic invoice / bill list, under its
     Print and FTA buttons (?format=rcm, App\Support\RcmPrint); greyed out, with the reason, where it has none.
     $kind invoice / bill, $row the tbl_invoice / tbl_bill row --}}
@if (\App\Support\RcmPrint::offered($kind, $row))
@php($rcmProblem = \App\Support\RcmPrint::problem($kind, $row))
<a type="button" href="{{ \App\Support\RcmPrint::url(url('/'.$kind.'?id='.$row->id)) }}" target="_blank" class="btn btn-outline-success btn-sm mt-1 btnprintrcm{{ $rcmProblem ? ' disabled' : '' }}" style="width:100%;pointer-events:auto"
   title="{{ $rcmProblem ?: \App\Support\RcmPrint::LABEL.'. '.\App\Support\RcmPrint::TOOLTIP }}" @if ($rcmProblem) aria-disabled="true" onclick="return false" @endif><i class="fas fa-file-alt"></i> RCM</a>
@endif
