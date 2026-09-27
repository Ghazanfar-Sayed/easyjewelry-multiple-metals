{{-- Port of newstocktaking.php --}}
@extends('layouts.app')

@section('content')
<form type="action" method="post"  action="{{ url()->full() }}" >
@csrf

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Stocktakings</h1>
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

              <h3 class="card-title">New Stocktaking</h3>

            </div>

            <div class="col-md-2">
            </div>

            <div class="col-md-2">
            </div>

            <div class="col-md-2">
            </div>


            <div class="col-md-2">
            </div>

            <div class="col-md-2">
              <h3 class="card-title" style="float:right"><b><span class="branchnamenewstocktaking">{{ $branchname }}</span></b></h3>
              <input style="display:none" name="stocktakingbranch" value="{{ $branch }}"/>
            </div>

        </div>

        </div>

        <div class="card-body">

        <br>

        <div class="row">

        <div class="col-md-6">
            <label>Stocktaking #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="stocktakingnumber" id="stocktakingnumber"  value="{{ $autoincrement }}" autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
                      </div>
              </div>
            </div>

        <div class="col-md-6">
          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="date" id="date"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
          </div>
        </div>

        <br>

        <label>Barcodes</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>

        <div class="input-group" >
            <input  class="form-control" id="enteredbarcodesingle"   autocomplete="off" placeholder="Single Barcode" />
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-barcode" style="color:black"></i></span>
                  </div>

          </div>

          <br>
                <div class="input-group" >
                  <textarea  class="form-control" id="enteredbarcodes"   autocomplete="off" style="height:100px" onkeydown="if(event.keyCode===9){var v=this.value,s=this.selectionStart,e=this.selectionEnd;this.value=v.substring(0, s)+'\t'+v.substring(e);this.selectionStart=this.selectionEnd=s+1;return false;}" ></textarea>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-barcode" style="color:black"></i></span>
                  </div>
                  <button type="button" class="btn btn-warning" id="trasnferavailableitems" style="margin-left:1%"><i class="fas fa-check"></i></button>

          </div>

        <br>
        <br>



        <div class="row"  style="overflow:scroll;height:40vh">
          <div class="col-md-6 availableitems">


          </div>

          <div class="col-md-6 border-left missingitems">

          @foreach ($availableitems as $item)
          @php($rowavailableitems = $item['row'])

          <div class="input-group" id="barcodechecking{{ (int) $rowavailableitems->barcode }}" style="margin-bottom:1%">

                  <div class="input-group-prepend">
                    <span class="input-group-text"><b>{{ $rowavailableitems->barcode }}</b></span>
                  </div>

                    <input type="text" class="form-control" readonly value="{{ $rowavailableitems->description }}">



                  <div class="input-group-append">
                    <span class="input-group-text changefontcolor" style="color:red">{{ number_format((float) $rowavailableitems->gweight, $weight_accuracy) }}<b>&nbsp g</b></span>
                    @if ((int) $rowavailableitems->location != 0)
                      <span class="input-group-text changefontcolor" ><b>{{ $item['locationcode'] }}</b></span>
                    @endif

                  </div>
                  <input style="display:none" value="{{ $rowavailableitems->id }}" class="idmissing" name="idmissing[]"  />
                  <input style="display:none" value="{{ $rowavailableitems->gweight }}" class="gweight" />
                  <input style="display:none" value="{{ $rowavailableitems->pweight }}" class="pweight" />


          </div>

          @endforeach
          </div>
        </div>

        <br>
        <div class="row">

        <div class="col-md-6">

        <label>Total Available Quantity</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group" style="border:3px dashed green">
                  <input type="text" class="form-control autonumeric" name="totalquantityshowavailable" id="totalquantityshowavailable" value="0"     autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>Pcs</b></span>
                  </div>
          </div>



          <label>Total Available Gross Weight</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group" style="border:3px dashed green">
                  <input type="text" class="form-control autonumericweight" name="totalgweightshowavailable" id="totalgweightshowavailable"  value="0"   autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>


          <label>Total Available Pure Weight</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group" style="border:3px dashed green">
                  <input type="text" class="form-control autonumericweight" name="totalpweightshowavailable" id="totalpweightshowavailable" value="0"   autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>


          </div>


          <div class="col-md-6 border-left">

          <label>Total Missing Quantity</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group" style="border:3px dashed red">
                  <input type="text" class="form-control autonumeric" name="totalquantityshowmissing" id="totalquantityshowmissing" value="{{ $totalqty }}"   autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>Pcs</b></span>
                  </div>
          </div>



          <label>Total Missing Gross Weight</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group" style="border:3px dashed red">
                  <input type="text" class="form-control autonumericweight" name="totalgweightshowmissing" id="totalgweightshowmissing" value="{{ number_format((float) $totalgweight, $weight_accuracy) }}"     autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>


          <label>Total Missing Pure Weight</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group" style="border:3px dashed red">
                  <input type="text" class="form-control autonumericweight" name="totalpweightshowmissing" id="totalpweightshowmissing"  value="{{ number_format((float) $totalpweight, $weight_accuracy) }}"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>


          </div>

        </div>


        </div>
        <!-- /.card-body -->

        <div class="card-footer">
        <!--<button type="submit" class="btn btn-success btn-flat" id="savenewstocktaking" name="savenewstocktaking" style="float:right">Save</button>-->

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



  var branch = {{ $jsbranch }};

  var location = {{ $jslocation }};


  if(branch == 0){

    $('#togopagemodalchoosebranch').val("{{ url('/newstocktaking') }}?location="+location+"&branch=");

        $('#choosebranchmodal').modal({
                backdrop: 'static',
                keyboard: false
            });

  }

  $('#date').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   }).datepicker('setDate', new Date());


  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
  var weight_accuracy = {{ (int) $weight_accuracy }};
  var amount_accuracy = {{ (int) $amount_accuracy }};



  const autonumeric= {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : 0
     };

  AutoNumeric.multiple(".autonumeric",null, autonumeric);


  const autonumericweight = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : weight_accuracy,
     };

  AutoNumeric.multiple(".autonumericweight",null, autonumericweight);


        $("#trasnferavailableitems").on("click", function () {
    var enteredbarcodes = $('#enteredbarcodes').val();
    var enteredbarcodesarray = enteredbarcodes.split(/\s+/);

    // Array to track not found items
    var notFoundItems = [];

    $.each(enteredbarcodesarray, function(index, value) {
        var barcodeElement = $('.missingitems > #barcodechecking' + Number(value));
        if (barcodeElement.length > 0) {
            // Item exists, process it
            barcodeElement.appendTo(".availableitems");
            barcodeElement.find('.changefontcolor').css("color", "green");
            barcodeElement.find('.idmissing').attr("name", "idavailable[]");
        } else {
            // Item not found, add to notFoundItems
            notFoundItems.push(value);
        }
    });

    // If there are any not found items, show them in SweetAlert2
    if (notFoundItems.length > 0) {


        swal({
                            title: "Not Found/Duplicate",
                            text: notFoundItems.join('\n'), // Join with <br> for line breaks
                            icon: "warning",
                            buttons: false,
                          })
    }

    // Clear the input field
    $('#enteredbarcodes').val("");

    // Call your totals calculation function
    calculatetotals();
});


      $("#enteredbarcodesingle").on("change keyup", function () {

      var numberonly = $(this).val().replace(/[^0-9]/g,"");

      if(numberonly.length == 6){
        var barcodeElement = $('.missingitems > #barcodechecking' + Number($(this).val()));
          if (barcodeElement.length > 0) {
        $('#barcodechecking'+Number($(this).val())).appendTo(".availableitems");
        $('#barcodechecking'+Number($(this).val())).find('.changefontcolor').css("color","green");
        $('#barcodechecking'+Number($(this).val())).find('.idmissing').attr("name","idavailable[]");
          }else{
            swal({
                              title: "Not Found/Duplicate",
                              text: $(this).val(), // Join with <br> for line breaks
                              icon: "warning",
                              buttons: false,
                            })
          }

        $('#enteredbarcodesingle').val("");

        calculatetotals()

      }



      });

  function calculatetotals(){
    // Calculate Missing
    var totalqty = $('.missingitems').children().length;
    var totalgweight = 0;
    var totalpweight = 0;

    $(".missingitems").find(".input-group").each(function () {

      totalgweight = Number(totalgweight) + Number($(this).find(".gweight").val());
      totalpweight = Number(totalpweight) + Number($(this).find(".pweight").val());

    });

    AutoNumeric.getAutoNumericElement('#totalquantityshowmissing').set(totalqty);
    AutoNumeric.getAutoNumericElement('#totalgweightshowmissing').set(totalgweight);
    AutoNumeric.getAutoNumericElement('#totalpweightshowmissing').set(totalpweight);

    // Calculate Available

    var totalqty = $('.availableitems').children().length;
    var totalgweight = 0;
    var totalpweight = 0;

    $(".availableitems").find(".input-group").each(function () {

      totalgweight = Number(totalgweight) + Number($(this).find(".gweight").val());
      totalpweight = Number(totalpweight) + Number($(this).find(".pweight").val());

    });

    AutoNumeric.getAutoNumericElement('#totalquantityshowavailable').set(totalqty);
    AutoNumeric.getAutoNumericElement('#totalgweightshowavailable').set(totalgweight);
    AutoNumeric.getAutoNumericElement('#totalpweightshowavailable').set(totalpweight);


  }

});
</script>
@endpush
