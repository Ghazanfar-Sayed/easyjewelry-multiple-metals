{{-- Port of enterjournal.php — PORT-ERA ADDITION: multi-line General Journal (partials/general-journal-form); keep on re-port --}}
@extends('layouts.app')

@push('head')
@include('partials.general-journal-styles')
@endpush

@section('content')
<form type="action" method="post" action="{{ request()->fullUrl() }}">
@csrf

  <div class="content-wrapper gj-page">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Journals</h1>
          </div>
        </div>
      </div>
    </section>

    <section class="content">
      <div class="container-fluid">
        <input style="display:none" class="enterjournalbranch" name="enterjournalbranch" value="{{ $branch }}"/>

        @include('partials.general-journal-form', [
            'mode' => 'create',
            'journalNo' => $nextjournalid,
            'currencyAbb' => fetchcurrencyabb($currency),
            'branchName' => (string) fetchbranchname($branch),
            'dateValue' => (string) old('date', ''),
            'memo' => (string) old('memo', ''),
            'rateField' => 'exchangerateenterjournal',
            'rateValue' => old('exchangerateenterjournal', '1'),
            'saveName' => 'saveenterjournal',
        ])
      </div>
    </section>
  </div>

</form>
@endsection

@push('scripts')
<script>
$(document).ready (function (){

  var branch = {{ $branch !== null ? (int) $branch : 0 }};

if(branch == 0){
  $('#togopagemodalchoosebranch').val("{{ url('/enterjournal') }}?branch=");
      $('#choosebranchmodal').modal({
              backdrop: 'static',
              keyboard: false
          });
}

  var currency = {{ (int) $currency }}

  $(document).on('change ','#currency', function(){
      if ($(this).val() != currency){
        window.location = window.location.pathname+"?branch="+branch+"&currency="+$(this).val();
      }
  })

  var ptype = 2;
  var pid = $('#currency').val();

              $.ajax({
                        url:"{{ url('/ajax/ajaxedit') }}",
                        method:"get",
                        data:{id:pid,type:ptype},
                        success:function(data){
                          $('#currencyabb').val(data['currency_abbreviation']);
                          $('.currency_abbchange').text(data['currency_abbreviation']);
                          AutoNumeric.getAutoNumericElement('#exchangerateenterjournal').set(data['exchange_rate']);
                        }
    });

});
</script>
@endpush
