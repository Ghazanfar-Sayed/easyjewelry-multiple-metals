{{-- Port of openmetal.php --}}
@extends('layouts.app')
{{-- the global view composer overwrites $branch with the session branch; restore the page's branch --}}
@php($branch = $pagebranch)

@section('content')
{{-- Legacy wrapped modals/modalentersubdetails.php AND the content-wrapper in one <form>;
     the modal's Save button / dgweight[] inputs must be inside this form, so the modal is
     included here instead of being pushed to the 'modals' stack (which renders outside the form). --}}
<form type="action" method="post" action="{{ url('/openmetal?branch='.$branch) }}">
@csrf

@include('modals.modalentersubdetails')

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Openings</h1>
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

            <h3 class="card-title">Open Metal</h3>

            </div>

            {{-- Fix / Unfix and Hedge, as on Enter Bill (App\Support\OpeningPricing) --}}
            @include('partials.opening-pricing-header', ['opening' => null])

            <div class="col-md-4"></div>


            <div class="col-md-2">
              <h3 class="card-title" style="float:right"><b><span class="branchnameopenmetal">{{ fetchbranchname($branch) }}</span></b></h3>
              <input style="display:none" name="openmetalbranch" value="{{ $branch }}"/>
            </div>


          </div>

        </div>
        <div class="card-body">

        <div class="row">

          <div class="col-md-4">

            <label>Opening #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="openingnumber" id="openingnumber"  value="{{ $rowopeningid->Auto_increment ?? '' }}" autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
                      </div>
              </div>

          </div>

          <div class="col-md-4">

          <label>From</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <select class="form-control" name="from_party" id="from_party" required>
                    <option value="" disabled @selected(! $defaultshareholder)>Select Shareholder</option>
                    @foreach ($shareholders as $shareholderid => $shareholdername)
                      <option value="{{ $shareholderid }}" @selected((int) $defaultshareholder === (int) $shareholderid)>{{ $shareholdername }}</option>
                    @endforeach
                  </select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user-tie" style="color:black"></i></span>
                  </div>
                </div>

          </div>

          <div class="col-md-4">

          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="date" id="date"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>

          </div>


          </div>

        {{-- Rate (Ounce) of a Fix / hedged opening, Rate (g), the metal value preview --}}
        @include('partials.opening-pricing-rates', ['opening' => null, 'branch' => $branch])

        <br>
        <table id="table" class="table table-bordered">
          <thead>
            <th>Item</th>
            <th>Description</th>
            <th>Purity</th>
            <th>Quantity</th>
            <th>Gross Weight</th>
            <th>Pure Weight</th>
            <th>Unit Making</th>
            <th>Total Making</th>

            <th>
                <!--<a  class="btn btn-success btnadd" name="add" role="button" style="width:100%"><i   class="fas fa-plus"></i></a>-->
            </th>
          </thead>

        </table>

        <a  class="btn btn-success  btnadd" name="add" role="button" style="float:right;margin:0.1%;"><i   class="fas fa-plus"></i></a>

      <a  class="btn btn-warning  btnaddduplicate" name="add" role="button" style="float:right;margin:0.1%;"><i   class="fas fa-copy"></i></a>





        <br>

        <div class="row">
        <div class="col-md-4">
          <label>Total Quantity</label>
                <div class="input-group">
                  <input type="text" class="form-control autonumeric" name="totalquantityshow" id="totalquantityshow"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>Pcs</b></span>
                  </div>
          </div>
          </div>

        {{-- several metals in the table: their grams are never added (the totals per metal below) --}}
        <div class="col-md-4 ej-mixed-hide">
          <label>Total Gross Weight</label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericweight" name="totalgweightshow" id="totalgweightshow"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>
          </div>
          <div class="col-md-4 ej-mixed-hide">
          <label>Total Pure Weight</label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericweight" name="totalpweightshow" id="totalpweightshow"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>
          </div>



        </div>
        @if ($showmetals)
        {{-- the totals of each metal of the lines (filled by metaltotalcalc()) --}}
        <div id="openmetaltotals" class="mt-2" style="display:none">
          <label>Totals per metal</label>
          <ul class="list-unstyled mb-0" id="openmetaltotalslist"></ul>
        </div>
        @endif
        <!-- /.card-body -->
        <br>
        <br>
        {{-- the customer message of this document's hedge voucher (only while Hedge is chosen) --}}
        <div class="px-3">@include('partials.hedge-voucher-message', ['hedge' => '#openinghedgetype', 'stored' => null])</div>

        <div class="card-footer">
        <button type="button" class="btn btn-success btn-flat" id="nextopenentersubdetails" name="nextopenentersubdetails" style="float:right">Next</button>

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


  var branch = {{ $branch != null ? (int) $branch : 0 }};

    if(branch == 0){

      $('#togopagemodalchoosebranch').val("{{ url('/openmetal') }}?branch=");

          $('#choosebranchmodal').modal({
                  backdrop: 'static',
                  keyboard: false
              });


    }



     $('#nextopenentersubdetails').on('click', function() {

        var barcodeablecount = 0;

         $('.pbarcodeable').each(function () {
            if ($(this).val() == 1){
                barcodeablecount++;
            }
        });


        if(barcodeablecount > 0){
            $('#entersubdetailsmodal').modal({
            backdrop: 'static',
            keyboard: false
            });
        }else{
            $("#saveopenmetal").click();
        }


  });



  $('#date').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   }).datepicker('setDate', new Date());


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



  const autonumericamount = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      decimalPlaces : amount_accuracy,
     };

  AutoNumeric.multiple(".autonumericamount",null, autonumericamount);






  var count  = 0
  $(document).on('click','.btnadd', function(){

            count ++;

            var html='';
            html+='<tbody>';

            html+='<tr style="border-bottom:2px solid green">';
            html+='<td><select class="form-control pid pid'+count+' " name="item_id[]" id="'+count+'"  style="width:100%"  required><option value="" disabled selected>Select Item</option>{!! fetchselectitems($branch) !!}</select></td>';
            html+='<td><input type="text" class="form-control  pdesc " name="productdesc[]" autocomplete="off" placeholder="Description" required ></td>';
            html+='<td><input type="text"   class="form-control  ppurity autonumericweightrow'+count+' " name="productpurity[]" autocomplete="off" placeholder="Purity"  required ></td>';
            html+='<td><input type="text" class="form-control  pqty   autonumericrow'+count+' " name="productqty[]" autocomplete="off" placeholder="Quantity"  required ></td>';
            html+='<td><input type="text"   class="form-control  pgweight autonumericweightrow'+count+'" name="productgweight[]" autocomplete="off" placeholder="Gross Weight"  required ></td>';
            html+='<td><input type="text"   class="form-control ppweight autonumericweightrow'+count+'" name="productpweight[]" autocomplete="off" placeholder="Pure Weight"   readonly></td>';
            html+='<td ><input type="text"   class="form-control  punitmaking autonumericamountrow'+count+'" name="productunitmaking[]" autocomplete="off" placeholder="Unit Making"  required > </td>';
            html+='<td ><input type="text"   class="form-control  ptotalmaking autonumericamountrow'+count+'" name="producttotalmaking[]" autocomplete="off" placeholder="Total Making"   required ></td>';
            html+='<td ><a  class="btn btn-danger btnremove" name="remove" role="button" style="width:100%;height:100%"><i class="fas fa-trash"></i></a><input style="display:none" class="pbarcodeable" name="productbarcodeable[]"></td>';
            html+='</tr>';


            html+='</tbody>';

            $('#table').append(html);
            $('.pid'+count).selectize();

            AutoNumeric.multiple(".autonumericrow"+count,null, autonumeric);
            AutoNumeric.multiple(".autonumericweightrow"+count,null, autonumericweight);
            AutoNumeric.multiple(".autonumericamountrow"+count,null, autonumericamount);


            $(".pid").on('change' , function(e){




              var pid = $(this).val();
              var tbody=$(this).parent().parent().parent();
              var ptype = 7;

              var rowcount = tbody.find(".pid").attr("id");


              $('.pid'+rowcount).data('selectize').lock();


           $.ajax({


                          url:"{{ url('/ajax/ajaxedit') }}",
                          method:"get",
                          data:{id:pid,type:ptype},
                          success:function(data){

                            tbody.find('.pdesc').val(data['description']);
                            AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppurity').set(data['actual_purity']);
                            tbody.find('.ppurity').trigger("change");
                            tbody.find('.pbarcodeable').val(data['barcodeable']);
                            if(data['barcodeable'] == 1){
                              AutoNumeric.getAutoNumericElement('.autonumericrow'+rowcount+'.pqty').update({minimumValue: 1});
                            }else{
                              AutoNumeric.getAutoNumericElement('.autonumericrow'+rowcount+'.pqty').update({minimumValue: 0});

                            }
                          }

               })

             });

             $(".pgweight,.ppurity").on('change keyup' , function(e){


                var tbody = $(this).parent().parent().parent();
                var rowcount = tbody.find(".pid").attr("id");

                var val = tbody.find('.pgweight').val().replace(/,/g,'') * tbody.find('.ppurity').val().replace(/,/g,'');

                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppweight').set(val);

             });


             $(".pgweight,.punitmaking").on('change keyup' , function(e){

                var tbody = $(this).parent().parent().parent();
                var rowcount = tbody.find(".pid").attr("id");

                var val = tbody.find('.punitmaking').val().replace(/,/g,'') * tbody.find('.pgweight').val().replace(/,/g,'') ;

                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.ptotalmaking').set(val);

                });

                $(".ptotalmaking").on('change keyup' , function(e){

                var tbody = $(this).parent().parent().parent();
                var rowcount = tbody.find(".pid").attr("id");

                var val =  tbody.find('.ptotalmaking').val().replace(/,/g,'') / tbody.find('.pgweight').val().replace(/,/g,'');

                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.punitmaking').set(val);

                });


      });



          $(document).on('click','.btnremove', function(){

                $(this).closest('tbody').remove();

          })

          $(document).on('click','.btnaddduplicate', function(){
            var tbody = $('tbody').last()
            var pid = tbody.find(".pid").val();
            var pqty = tbody.find(".pqty").val();
            var punitmaking = tbody.find(".punitmaking").val();



            $('.btnadd').click();

            $('select.pid').last().data('selectize').setValue(pid);

            var countduplicate  = $('select.pid').last().attr("id");

            AutoNumeric.getAutoNumericElement('.autonumericrow'+countduplicate+'.pqty').set(pqty);
            AutoNumeric.getAutoNumericElement('.autonumericamountrow'+countduplicate+'.punitmaking').set(punitmaking);
            $('.autonumericamountrow'+countduplicate+'.punitmaking').trigger("change");




          });


          function totalcalc() {

                      var tqty = 0;

                      $(".pqty").each(function () {
                          tqty = Number(tqty) + Number($(this).val().replace(/,/g,''));
                      });

                      var tgweight = 0;

                      $(".pgweight").each(function () {
                        tgweight = Number(tgweight) + Number($(this).val().replace(/,/g,''));
                        });

                      var tpweight = 0;

                      $(".ppweight").each(function () {
                        tpweight = Number(tpweight) + Number($(this).val().replace(/,/g,''));
                        });

                    AutoNumeric.getAutoNumericElement('#totalquantityshow').set(tqty);
                        AutoNumeric.getAutoNumericElement('#totalgweightshow').set(tgweight);
                        AutoNumeric.getAutoNumericElement('#totalpweightshow').set(tpweight);

                    metaltotalcalc();


              setTimeout(totalcalc, 500);
            }

      // the totals of each metal (a branch that trades more than one metal): item id => metal id
      var itemmetals = @json((object) $itemmetals);
      var metalnames = @json((object) $metalnames);
      var metalorder = @json(array_keys($metalnames));

      function metaltotalcalc() {
          if (! $('#openmetaltotals').length) {
              return;
          }

          var num = function (el) { return Number((el.val() || '').replace(/,/g,'')) || 0; };
          var totals = {};

          $('#table tbody').each(function () {
              var item = $(this).find('select.pid').val();
              if (! item) {
                  return;
              }
              var metal = itemmetals[item] || 1;
              totals[metal] = totals[metal] || {qty: 0, gweight: 0, pweight: 0};
              totals[metal].qty += num($(this).find('.pqty'));
              totals[metal].gweight += num($(this).find('.pgweight'));
              totals[metal].pweight += num($(this).find('.ppweight'));
          });

          var html = '';
          var count = 0;
          $.each(metalorder, function (i, metal) {
              var t = totals[metal];
              if (! t) {
                  return;
              }
              count++;
              html += '<li class="ej-metal-total" data-metal="' + metal + '"><b>' + $('<span>').text(metalnames[metal]).html() + '</b>: '
                  + t.qty + ' Pcs · ' + t.gweight.toFixed(weight_accuracy) + ' g gross · ' + t.pweight.toFixed(weight_accuracy) + ' g pure</li>';
          });

          if ($('#openmetaltotalslist').html() !== html) {
              $('#openmetaltotalslist').html(html);
          }
          $('#openmetaltotals').toggle(count > 0);
          // one metal: the usual totals; several: their grams are never added
          $('.ej-mixed-hide').toggle(count <= 1);
      }

      totalcalc();


      function validatebutton(){
              if($('tbody').length <= 0){
                  $('#nextopenentersubdetails').attr("disabled","disabled");
              }else{
                $('#nextopenentersubdetails').attr("disabled",false);
              }
              setTimeout(validatebutton, 500);
            }

      validatebutton();




});
</script>
@endpush
