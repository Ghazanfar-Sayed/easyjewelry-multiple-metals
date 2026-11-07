{{-- Port of barcodeitemsshow.php --}}
@extends('layouts.app')

@section('content')
  @include('partials.barcodeprintingsetup')

<form type="action" method="post"  action="{{ url('/barcodeitemsshow?type='.$type.'&id='.$id) }}" >
@csrf

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Barcode Items View</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">

          <div class="row">

            <div class="col-md-2">

              <h3 class="card-title">Barcode Items</h3>

            </div>

        </div>

        </div>

        <div class="card-body">

        <div class="row">

          <div class="col-md-6">
            <label>{{ $name }} #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="number" id="number"  value="{{ $rowbasedontype->id ?? '' }}" autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
                      </div>
              </div>
          </div>

          <div class="col-md-6">
          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="date" id="date"  autocomplete="off" placeholder="dd/mm/yyyy" value="{{ date('d/m/Y', strtotime((string) ($rowbasedontype->date ?? ''))) }}" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
          </div>

          </div>

        <br>
        <br>
        <button type="button"  class="btn btn-primary btnselectdeselect" value="1"><i class="far fa-check-square fa-2x"></i></button>
        <br>
        <br>
        <table id="table" class="table table-bordered">
        <thead>

            <th>Print</th>
            <th>#</th>
            <th>Item Code</th>
            <th>Description</th>
            <th>Barcode</th>
            <th>Gross Weight (g)</th>
            <th>Gross Weight Tag (g)</th>
            <th>Remarks</th>
            <th>Location</th>

        </thead>

        <tbody>
            @foreach ($groups as $group)
                <tbody>
                @foreach ($group['rows'] as $row)
                    @php($rowsubdetails = $row['sub'])
                    @php($rowitemcode = $row['item'])
                    <tr>
                    <td><input type="checkbox" class="form-control" checked="checked" tabindex="-1"></td>
                    <td><input style="display:none" value="{{ $rowsubdetails->id }}" name="itemsubdetailid[]" ><input type="hidden" value="{{ \App\Support\EditGuard::token('barcode', $rowsubdetails->id) }}" name="itemsubdetailtoken[]"><input class="eachkarat" style="display:none" value="{{ $rowitemcode->karat ?? '' }}" ><input class="form-control" value="{{ $row['count'] }}" tabindex="-1" readonly></td>
                    <td><input  class="form-control eachitem_code" value="{{ $rowitemcode->item_code ?? '' }}" tabindex="-1" readonly></td>
                    <td><input  class="form-control" value="{{ $rowsubdetails->description }}" tabindex="-1" readonly></td>
                    <td><input class="form-control eachbarcode"  value="{{ $rowsubdetails->barcode }}" tabindex="-1" readonly></td>
                    <td><input  class="form-control autonumericweight eachgweight"  value="{{ $rowsubdetails->gweight }}" name="itemsubdetailgweight[]" {!! $row['readonly'] !!}><input style="display:none" value="{{ $rowsubdetails->branch }}" class="eachbranch" ></td>
                    <td><input  class="form-control autonumericweight eachgweighttag"  value="{{ $rowsubdetails->gweighttag }}" name="itemsubdetailgweighttag[]" {!! $row['readonly'] !!}></td>
                    <td><input  class="form-control  eachremarks"  value="{{ $rowsubdetails->remarks }}" name="itemsubdetailremarks[]" {!! $row['readonly'] !!}></td>

                    <td>
                    <select  class="form-control itemsubdetaillocation" name="itemsubdetaillocation[]"   {!! $row['readonly'] !!}>
                        <option value="0" selected>Select Location</option>
                        @if ((int) $rowsubdetails->location != 0)
                        <option value="{{ $rowsubdetails->location }}" selected>{{ $row['locationcode'] }}</option>
                        @endif
                        {!! $locationoptions !!}</select></td>

                    </tr>
                @endforeach

                <tr>
                <td></td>
                <td></td>
                <td></td>
                <td></td>
                <td><input  class="form-control autonumericweight" value="{{ $group['detailgweight'] }}" readonly></td>
                <td><input  class="form-control autonumericweight totalgweight" value="{{ $group['tgweight'] }}"  readonly></td>
                <td></td>
                <td></td>

                </tr>
                <tbody>
            @endforeach
        </tbody>


        </table>


        <br>

        </div>
        <!-- /.card-body -->

        <div class="card-footer">

        <button type="submit" class="btn btn-success btn-flat" id="savebarcodeitemsshow" name="savebarcodeitemsshow" style="float:right;margin-left:2%">Save</button>
        <button type="button"  class="btn btn-warning" style="float:right;margin-left:2%" onclick="generatezplandprint()"><b>Print</b></button>
        <select class="form-control" id="selected_device" style="float:right;width:20%" onchange=onDeviceSelected(this);  ></select>


        </div>
        <!-- /.card-footer-->

      </div>
      <!-- /.card -->

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->

</form>
@endsection

@push('scripts')
<script>
$(document).ready (function (){

  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
  var weight_accuracy = {{ (int) $weight_accuracy }};
  var amount_accuracy = {{ (int) $amount_accuracy }};

  const autonumericweight = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : weight_accuracy,
     };

  AutoNumeric.multiple(".autonumericweight",null, autonumericweight);


  $(".eachgweight").on('change keyup' , function(e){


        var tbody = $(this).parent().parent().parent();
        var tr =  $(this).parent().parent();
        var val = 0;

        AutoNumeric.getAutoNumericElement(tr.find('.eachgweighttag').get(0)).set($(this).val().replace(/,/g,''));


        tbody.find('.eachgweight').each(function () {
            val = Number(val) +  Number ( $(this).val().replace(/,/g,'') );
        });


        AutoNumeric.getAutoNumericElement(tbody.find('.totalgweight').get(0)).set(val);
   });

   $(".btnselectdeselect").on('click' , function(e){

    var cardbody = $(this).parent();

    cardbody.find("input:checkbox").prop('checked', $(this).prop("checked"))

        if($(this).val() == 1){
            cardbody.find('input:checkbox').prop("checked",false);
            $(this).html('<i class="far fa-square fa-2x"></i>');
            $(this).val(0);
        }else if($(this).val() == 0){
            cardbody.find('input:checkbox').prop("checked",true);
            $(this).html('<i class="far fa-check-square fa-2x"></i>');
            $(this).val(1);
        }

   });

});
</script>
@endpush
