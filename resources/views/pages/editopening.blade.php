{{-- Port of editopening.php --}}
@extends('layouts.app')
{{-- the global view composer overwrites $branch with the session branch; restore the page's branch --}}
@php($branch = $pagebranch)

@section('content')
{{-- Legacy wrapped modals/modalentersubdetails.php AND the content-wrapper in one <form>;
     the modal's Save button / dgweight[] inputs must be inside this form, so the modal is
     included here instead of being pushed to the 'modals' stack (which renders outside the form). --}}
<form type="action" method="post" action="{{ url('/editopening?id='.$id) }}">
  <x-edit-guard doc="opening" />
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

            <h3 class="card-title">Edit Opening</h3>

            </div>

            {{-- Fix / Unfix and Hedge, as on Enter Bill (App\Support\OpeningPricing) --}}
            @include('partials.opening-pricing-header', ['opening' => $roweditopening])

            <div class="col-md-4"></div>


            <div class="col-md-2">
              <h3 class="card-title" style="float:right"><b><span class="branchnameeditopenning">{{ fetchbranchname($branch) }}</span></b></h3>
              <input style="display:none" name="editopenningbranch" value="{{ $branch }}"/>
            </div>


          </div>

        </div>
        <div class="card-body">

        <div class="row">

          <div class="col-md-4">

            <label>Opening #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="openingnumber" id="openingnumber"   autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
                      </div>
              </div>

          </div>

          <div class="col-md-4">

          <label>From</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  {{-- every opening goes into Shareholders, an older one too once it is edited --}}
                  <select class="form-control" name="from_party" id="from_party" required>
                    <option value="" @selected((int) ($roweditopening->from_party ?? 0) === 0)>Select Shareholder</option>
                    @foreach ($shareholders as $shareholderid => $shareholdername)
                      <option value="{{ $shareholderid }}" @selected((int) ($roweditopening->from_party ?? 0) === (int) $shareholderid)>{{ $shareholdername }}</option>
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
        @include('partials.opening-pricing-rates', ['opening' => $roweditopening, 'branch' => $branch])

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
                <a  class="btn btn-success btnadd" name="add" role="button" style="width:100%"><i   class="fas fa-plus"></i></a>
            </th>
          </thead>

        </table>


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

        <div class="col-md-4">
          <label>Total Gross Weight</label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericweight" name="totalgweightshow" id="totalgweightshow"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>
          </div>
          <div class="col-md-4">
          <label>Total Pure Weight</label>
                <div class="input-group">
                  <input type="text" class="form-control autonumericweight" name="totalpweightshow" id="totalpweightshow"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>
          </div>



        </div>
        <!-- /.card-body -->
        <br>
        <br>
        {{-- the customer message of this document's hedge voucher (only while Hedge is chosen) --}}
        <div class="px-3">@include('partials.hedge-voucher-message', ['hedge' => '#openinghedgetype', 'stored' => $roweditopening->print_message ?? null])</div>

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
            $("#saveeditopenning").click();
        }


  });



  $('#date').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',

   })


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
            html+='<td><input type="text" class="form-control  pdesc pdesc'+count+' " name="productdesc[]" autocomplete="off" placeholder="Description" required ></td>';
            html+='<td><input type="text"   class="form-control  ppurity autonumericweightrow'+count+' " name="productpurity[]" autocomplete="off" placeholder="Purity"  required ></td>';
            html+='<td><input type="text" class="form-control  pqty   autonumericrow'+count+' " name="productqty[]" autocomplete="off" placeholder="Quantity"  required ></td>';
            html+='<td><input type="text"   class="form-control  pgweight autonumericweightrow'+count+'" name="productgweight[]" autocomplete="off" placeholder="Gross Weight"  required ></td>';
            html+='<td><input type="text"   class="form-control ppweight autonumericweightrow'+count+'" name="productpweight[]" autocomplete="off" placeholder="Pure Weight"   readonly></td>';
            html+='<td ><input type="text"   class="form-control  punitmaking autonumericamountrow'+count+'" name="productunitmaking[]" autocomplete="off" placeholder="Unit Making"  required > </td>';
            html+='<td ><input type="text"   class="form-control  ptotalmaking autonumericamountrow'+count+'" name="producttotalmaking[]" autocomplete="off" placeholder="Total Making"   required ></td>';
            html+='<td ><a  class="btn btn-danger btnremove btnremove'+count+'" name="remove" role="button" style="width:100%;height:100%"><i class="fas fa-trash"></i></a><input style="display:none;" class="pbarcodeable pbarcodeable'+count+'" name="productbarcodeable[]"><input style="display:none" class="pindetailsid pindetailsid'+count+'" name="productindetailsid[]"></td>';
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

                // A line with sold / layaway / Shopify pieces is locked ("disabled" does not stop clicks on an <a>).
                if ($(this).attr('disabled')) {
                    return;
                }

                $(this).closest('tbody').remove();

          })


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


              setTimeout(totalcalc, 500);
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





      $('#openingnumber').val({{ (int) ($roweditopening->id ?? 0) }});
      $('#date').val("{{ $roweditopening ? date('d/m/Y', strtotime($roweditopening->date)) : '' }} ");


      var editcount = 0;
@foreach ($details as $d)
@php($roweditopeningdetails = $d['row'])
                $('.btnadd').click();
                editcount++;

                $('.pid'+editcount).data('selectize').setValue("{{ $roweditopeningdetails->item_id }}" ,1);
                $('.pdesc'+editcount).val({!! json_encode((string) $roweditopeningdetails->description) !!});
                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+editcount+'.ppurity').set({{ (float) $roweditopeningdetails->purity }});
                AutoNumeric.getAutoNumericElement('.autonumericrow'+editcount+'.pqty').set({{ (float) $roweditopeningdetails->quantity }});
                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+editcount+'.pgweight').set({{ (float) $roweditopeningdetails->gweight }});
                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+editcount+'.ppweight').set({{ (float) $roweditopeningdetails->pweight }});





                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+editcount+'.punitmaking').set({{ (float) $roweditopeningdetails->unitmaking }});
                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+editcount+'.ptotalmaking').set({{ (float) $roweditopeningdetails->totalmaking }});
                $('.pbarcodeable'+editcount).val({{ (int) $d['barcodeable'] }});
                $('.pid'+editcount).data('selectize').lock();

                // As editbillwholesale: the modal loads this line's existing pieces (barcode, weights) by its id.
                $('.pindetailsid'+editcount).val("{{ $roweditopeningdetails->id }}");

@if ($d['tid'] > 0)
                $('.btnremove'+editcount).attr("disabled","disabled");
                AutoNumeric.getAutoNumericElement('.autonumericrow'+editcount+'.pqty').update({minimumValue: {{ $d['tid'] }} });
@endif

@endforeach





});
</script>
@endpush
