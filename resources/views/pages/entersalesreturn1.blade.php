{{-- Port of entersalesreturn1.php --}}
@extends('layouts.app')

@push('modals')
@include('modals.modalentersubdetails')
@endpush

@section('content')
<form type="action" method="post"  action="{{ url('/entersalesreturn1?party='.$party.'&branch='.$branch) }}" id="entersalesreturnform">
@csrf

<div class="modal fade" id="selectitemsalesreturnmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-xl success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-plus fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Select Item</b></h3>

      <table class="table table-bordered" id="tableselctitemsalesreturn" width="100%" >

      <thead>
       <tr>

      <th>Date</th>
      <th>Invoice #</th>
      <th>Item</th>
      <th>G.Weight</th>
      <th>P.Weight</th>
      <th>Total</th>
      <th>Add</th>

      </tr>
      </thead>

            @foreach ($invoiceditems as $entry)
            @php($rowinvoiceditems = $entry['row'])
            @php($rowitem = $entry['item'])
            <tr>
            <td data-sort="{{ strtotime($rowinvoiceditems->date) }}"><font color="red"><b>{{ date('d/M/Y', strtotime($rowinvoiceditems->date)) }}<b></font></td>
            <td><b>{{ $rowinvoiceditems->id }}<b></td>
            <td>{{ $rowitem->item_code }}</td>
            <td>{{ number_format((float) $rowinvoiceditems->gweight, $weight_accuracy) }} <b>g</b></td>
            <td>{{ number_format((float) $rowinvoiceditems->pweight, $weight_accuracy) }} <b>g</b></td>
            <td>{{ number_format((float) $rowinvoiceditems->total, $amount_accuracy) }} <b>{{ fetchcurrencyabb($rowinvoiceditems->currency) }}</b></td>
            <td><a  class="btn btn-success btnadd1" name="add" role="button" style="width:100%"><i   class="fas fa-plus"></i></a><input class="itemidadditemsalesreturn" value="{{ $rowinvoiceditems->item_id }}" style="display:none" />
                  <input class="gweightadditemsalesreturn" value="{{ $rowinvoiceditems->gweight }}" style="display:none" />
                   <input class="pweightadditemsalesreturn" value="{{ $rowinvoiceditems->pweight }}" style="display:none" />
                   <input class="totaladditemsalesreturn" value="{{ $rowinvoiceditems->total }}" style="display:none" />
                   <input class="itemdetailsidadditemsalesreturn" value="{{ $rowinvoiceditems->item_details_id }}" style="display:none" />
                   <input class="invoiceidadditemsalesreturn" value="{{ $rowinvoiceditems->id }}" style="display:none" />
                   </td>

            </tr>
            @endforeach


    </table>

          </div>

          <a  class="btn btn-success btnadd" name="add" role="button" style="width:100%;display:none" ><i   class="fas fa-plus"></i></a>

      <div class="modal-footer">


      </div>


      </div>
  </div>
  </div>


  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Sales Return Credit Notes</h1>
          </div>

            <div class="col-sm-6">
                @include('partials.partybalance')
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
            <h3 class="card-title">Enter Sales Return Credit Note</h3>
          </div>

             <div class="col-md-2">
          </div>


          <div class="col-md-2">
            <select class="form-control" name="salesreturntype" id="salesreturntype" style="float:right;margin-left:1%" required>
                  <option value="" disabled >Select Type</option>
                  <option value="1" >Unfix</option>
                  <option value="2" selected>Fix</option>
              </select>
          </div>

          <div class="col-md-2">
              <select class="form-control" name="salesreturntax" id="salesreturntax"  style="float:right"  required>
                      <option value="" disabled >Select Taxation</option>
                      <option value="1" >Tax</option>
                      <option value="2"selected>Tax-Free</option>
              </select>
          </div>

        <div class="col-md-2">
          </div>


          <div class="col-md-2">
            <h3 class="card-title" style="float:right"><b><span class="branchnameentersalesreturn">{{ fetchbranchname($branch) }}</span></b></h3>
            <input style="display:none" name="entersalesreturnbranch" value="{{ $branch }}"/>
            <input type="hidden" name="{{ \App\Support\DocumentMetal::INPUT_SALES_RETURN }}" value="{{ $salesreturnmetal ?? '' }}"/>{{-- App\Support\ReturnMetal: the return's one metal (?metal=) --}}
            @include('partials.document-metal-badge', ['metalLabel' => $salesreturnmetal !== null ? \App\Support\Metal::label($salesreturnmetal) : null, 'metalChangeable' => count($salesreturnmetaloptions) > 1])
          </div>

          </div>
        </div>
        <div class="card-body">

        <div class="row">

          <div class="col-md-2">
            <label>Sales Return #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="salesreturnnumber" id="salesreturnnumber"  value="{{ $rowsalesreturnid->Auto_increment ?? '' }}" autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
                      </div>
              </div>
          </div>

          <div class="col-md-2">
          <label>Sales Return Ref </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="salesreturnrefnumber" id="salesreturnrefnumber"  value="" autocomplete="off" >
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-print" style="color:black"></i></span>
                      </div>
              </div>
          </div>

          <div class="col-md-6">
          </div>


          <div class="col-md-2">

@include('partials.document-metal-rate', ['rateMetal' => $salesreturnmetal ?? null, 'rateValue' => $salesreturnmetalrate ?? null, 'rateId' => 'salesreturnmetalrate'])
{{-- a return of a metal other than Gold (App\Support\SalesReturnMetalRate): its own rate per pure gram; Rate (Ounce) stays, hidden, posting what it always did --}}
<div @if (\App\Support\SalesReturnMetalRate::applies($salesreturnmetal ?? null)) style="display:none" @endif>
          <label>Rate (Ounce)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericexchangerate" name="metalozrate" id="metalozrate" placeholder="Rate (Ounce)"   autocomplete="off" @unless (\App\Support\SalesReturnMetalRate::applies($salesreturnmetal ?? null)) required @endunless readonly>

                  <div class="input-group-append">
                    <span class="input-group-text"><b>$</b></span>
                  </div>
                </div>
</div>

          </div>


          <div class="col-md-2" style="display:none">

              <label>Rate (g)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericexchangerate" name="metalgrate" id="metalgrate" placeholder="Rate (g)"   autocomplete="off" @unless (\App\Support\SalesReturnMetalRate::applies($salesreturnmetal ?? null)) required @endunless>

                  <div class="input-group-append">
                    <span class="input-group-text"><b>AED</b></span>
                  </div>
                </div>

        </div>


          <div class="col-md-2" style="display:none">
          <label>Exchanage Rate</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                <input type="text" class="form-control autonumericexchangerate" name="metalexchangerate" id="metalexchangerate"  placeholder="Exchange Rate ($/AED)" value="{{ number_format((float) $usd_aed_rate, (int) $exchange_rate_accuracy) }}"  autocomplete="off" required>

                  <div class="input-group-append">
                    <span class="input-group-text"><b>$/AED</b></span>
                  </div>

          </div>

          </div>

          </div>


        <br>

        <div class="row">

        <div class="col-md-3">
          <label>Date</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="date" id="date"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>
          </div>

            <div class="col-md-3">
            <label>Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group" >
                  <select  class="form-control party" name="party" id="party" autocomplete="off"   required><option value="" disabled selected>Select Party</option>{!! fetchselectparty($branch) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>

          </div>
            </div>

            <div class="col-md-3">
            <label>Currency </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                <input  class="form-control" name="currencyabb" id="currencyabb"  required disabled>

                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                  </div>

                  <input style="display:none" name="currency" id="currency">
          </div>
            </div>
            <div class="col-md-3">
            <label>Exchange Rate </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input  class="form-control autonumericexchangerate" name="exchangerateentersalesreturn" id="exchangerateentersalesreturn" type="text" autocomplete="off" value="1"   required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-chart-line" style="color:black"></i></span>
                  </div>
          </div>
            </div>

        </div>



        <br>
        <br>
        @include('pages.partials.return-note-fields', ['document' => 'invoice', 'row' => null, 'readonly' => false])

        <table id="table" class="table table-bordered">
          <thead>
            <th>Item</th>
            <th>Description</th>
            <th>Purity</th>
            <th>Quantity</th>
            <th>Gross Weight</th>
            <th>Pure Weight</th>
            <th>Subtotal Making</th>
            <th>Subtotal</th>
            <th>VAT</th>
            <th>Total</th>

            <th>
                <a  class="btn btn-success btnadditemsalesreturn" name="btnadditemsalesreturn"  data-toggle="modal" data-target="#selectitemsalesreturnmodal" data-backdrop="static" data-keyboard="false"  role="button" style="width:100%"><i   class="fas fa-plus"></i></a>
            </th>
          </thead>

        </table>


        <br>

        <div class="row">
        <div class="col-md-3">
          <label>Total Quantity</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumeric" name="totalquantityshow" id="totalquantityshow"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>Pcs</b></span>
                  </div>
          </div>
          </div>

        <div class="col-md-3">
          <label>Total Gross Weight</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericweight" name="totalgweightshow" id="totalgweightshow"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>
          </div>
          <div class="col-md-3">
          <label>Total Pure Weight</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericweight" name="totalpweightshow" id="totalpweightshow"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>
          </div>


          <div class="col-md-3">
          <label>Subtotal </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="subtotalamountshow" id="subtotalamountshow"   autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></span>
                  </div>
          </div>
          <label>VAT</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="vatamountshow" id="vatamountshow"   autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></span>
                  </div>
          </div>

          <label>Rounding</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="roundingamount" id="roundingamount"   autocomplete="off">
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></span>
                  </div>
          </div>


          <label>Total </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount" name="totalamountshow" id="totalamountshow"   autocomplete="off" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text currency_abbchange"><b>{{ fetchcurrencyabb(1) }}</b></span>
                  </div>
          </div>
          </div>


        </div>




        </div>
        <!-- /.card-body -->

        <div class="card-footer">
        <button type="button" class="btn btn-success btn-flat" id="nextopenentersubdetails" name="nextopenentersubdetails" style="float:right">Next</button>
        {{-- FTA plan R1.1: change the tax code of a line, with a reason --}}
        @include('partials.line-tax-codes', ['kind' => 'salesreturn', 'taxField' => 'salesreturntax'])

        </div>
        <!-- /.card-footer-->

      </div>
      <!-- /.card -->

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->

</form>
{{-- App\Support\ReturnMetal: choose the branch, then the return's metal (?branch=&metal=) --}}
@include('modals.modalchoosebranchmetal', ['wizardUrl' => url('/entersalesreturn1'), 'wizardBranch' => $branch, 'wizardMetalNeeded' => $salesreturnmetalneeded])
@endsection

@push('scripts')
@include('partials.document-metal-lines-js', ['lineMetal' => $salesreturnmetal, 'lineDocument' => 'sales return'])
<script>
$(document).ready (function (){

  // Legacy wrapped modals/modalentersubdetails.php inside this page's <form>;
  // move the modal (rendered by the layout's modal stack) back into the form so
  // its Save button and generated inputs are submitted with the page.
  $('#entersubdetailsmodal').prependTo('#entersalesreturnform');

  var role  = 1;

  var branch = {{ (int) $branch }};

var party = {{ (int) $party }};

  // no branch yet, or its metal still to be chosen: modals/modalchoosebranchmetal opens by itself (Branch, then Metal type)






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
        $("#saveentersalesreturn").click();
    }


    });


    $(".party").selectize();

    $('.party').on('change', function() {

    var pid = $(this).val();


    $.ajax({

      url:"{{ url('/ajax/ajaxgetpartybal') }}",
      method:"get",
      data:{id:pid},
      success:function(data){
        $("#partynamepartybalance").html("<h4><b>"+data[0]+"</b></h4>");
        $(".currency_abbpartybalance").html("<b>"+data[4]+"</b>");

        AutoNumeric.getAutoNumericElement('#metalbalancepartybalance').set(data[1]);
        AutoNumeric.getAutoNumericElement('#currencybalancepartybalance').set(data[2]);



        $('#currency').val(data[3]);
        $('#currencyabb').val(data[4]);
        $(".currency_abbchange").html("<b>"+data[4]+"</b>");
        AutoNumeric.getAutoNumericElement('#exchangerateentersalesreturn').set(data[5]);
        $("#exchangeratesalesreturn").change();

      },dataType:"json"

    })




    });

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



    const autonumericexchangerate = {
    modifyValueOnWheel: false,
    unformatOnSubmit : true,
    minimumValue: 0,
    decimalPlaces : exchange_rate_accuracy,
    };

    AutoNumeric.multiple(".autonumericexchangerate",null, autonumericexchangerate);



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
        html+='<td><select class="form-control pid pid'+count+' " name="item_id[]" id="'+count+'"  style="width:100%"  required readonly><option value="" disabled selected>Select Item</option>{!! fetchselectitems($branch, $salesreturnmetal) !!}</select></td>';
        html+='<td><input type="text" class="form-control  pdesc " name="productdesc[]" autocomplete="off" placeholder="Description" required readonly></td>';
        html+='<td><input type="text"   class="form-control  ppurity autonumericweightrow'+count+' " name="productpurity[]" autocomplete="off" placeholder="Purity"  required readonly></td>';
        html+='<td><input type="text" class="form-control  pqty   autonumericrow'+count+' " name="productqty[]" autocomplete="off" placeholder="Quantity" required readonly></td>';
        html+='<td><input type="text"   class="form-control  pgweight autonumericweightrow'+count+'" name="productgweight[]" autocomplete="off" placeholder="Gross Weight"  required readonly></td>';
        html+='<td><input type="text"   class="form-control ppweight autonumericweightrow'+count+'" name="productpweight[]" autocomplete="off" placeholder="Pure Weight"   readonly ></td>';
        html+='<td><input type="text"   class="form-control  punitmaking autonumericamountrow'+count+'" name="productunitmaking[]" autocomplete="off" placeholder="Unit Making"   required style="display:none;"><input type="text"   class="form-control  ptotalmaking autonumericamountrow'+count+'" name="producttotalmaking[]" autocomplete="off" placeholder="Subtotal Making"   required readonly></td>';
        html+='<td><input type="text"   class="form-control psubtotal autonumericamountrow'+count+'" name="productsubtotal[]" autocomplete="off" placeholder="Subtotal" readonly ></td>';
        html+='<td><input type="text"   class="form-control pvat autonumericamountrow'+count+'" name="productvat[]" autocomplete="off" placeholder="VAT"   readonly></td>';
        html+='<td><input type="text"   class="form-control ptotal autonumericamountrow'+count+'" name="producttotal[]" autocomplete="off" placeholder="Total"  readonly></td>';
        html+='<td><a  class="btn btn-danger btnremove" name="remove" role="button" style="width:100%;height:100%"><i class="fas fa-trash"></i></a><input style="display:none" name="producttaxable" class="ptaxable"><input style="display:none" class="pbarcodeable" name="productbarcodeable[]"><input style="display:none" class="pkarat"><input style="display:none" class="pmetaltype"><input style="display:none" class="ppreviousbarcode ppreviousbarcode'+count+'" name="productpreviousbarcode[]"><input style="display:none" class="ppreviousinvoiceid ppreviousinvoiceid'+count+'" name="productpreviousinvoiceid[]"></td>';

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
          var rowcount = tbody.find(".pid").attr("id");





          $('.pid'+rowcount).data('selectize').lock();

          var ptype = 7;

      $.ajax({


                      url:"{{ url('/ajax/ajaxedit') }}",
                      method:"get",
                      data:{id:pid,type:ptype,metal:ejDocumentMetal.id},
                      success:function(data){
                        if (ejDocumentMetal.missing(data)) { ejDocumentMetal.refused(pid, ptype, $('.pid'+rowcount)); return; }   // App\Support\ReturnMetal: of another metal

                        tbody.find('.pdesc').val(data['description']);
                        AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppurity').set(data['actual_purity']);
                        tbody.find('.ppurity').trigger("change");
                        tbody.find('.ptaxable').val(data['taxable']);
                        tbody.find('.pkarat').val(data['karat'] || '');   // karat rate of this line (navbar)
                        tbody.find('.pmetaltype').val(data['metal_type_id'] || '');   // its metal: only a Gold line takes a karat rate
                        tbody.find('.pbarcodeable').val(data['barcodeable'])



                      }

          })

        });

        $(".pgweight,.ppurity").on('change keyup' , function(e){


            var tbody = $(this).parent().parent().parent();
            var rowcount = tbody.find(".pid").attr("id");

            var val = tbody.find('.pgweight').val().replace(/,/g,'') * tbody.find('.ppurity').val().replace(/,/g,'');

            AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppweight').set(val);

            });



            $(".psubtotal").on('change keyup' , function(e){

            var tbody = $(this).parent().parent().parent();
            var rowcount = tbody.find(".pid").attr("id");


            var vat_rate = {{ $vat_rate }};
            if($('#salesreturntax').val() == 2 || tbody.find(".ptaxable").val() == 2 ){
                      vat_rate = 0;
            }

            var vat =  $(this).val().replace(/,/g,'') * (vat_rate / 100);
            var total = Number(vat) + Number($(this).val().replace(/,/g,''))


            AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.pvat').set(vat);
            AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.ptotal').set(total);

            });

            $(".ptotal").on('change keyup' , function(e){

                var tbody = $(this).parent().parent().parent();
                var rowcount = tbody.find(".pid").attr("id");


                var vat_rate = {{ $vat_rate }};
                if($('#salesreturntax').val() == 2 || tbody.find(".ptaxable").val() == 2 ){
                        vat_rate = 0;
                }

                var subtotal =  $(this).val().replace(/,/g,'') / ( 1+ (vat_rate / 100) );
                var vat = Number($(this).val().replace(/,/g,'')) -  Number(subtotal);

                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.psubtotal').set(subtotal);
                AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.pvat').set(vat);

            });


    });

    $(document).on('change keyup','.ptotalmaking,.punitmaking,.pgweight,.ppurity,#metalgrate,#metalozrate,#metalexchangerate,#salesreturntax,#currency,#exchangerateentersalesreturn', function(){

        var vat_rate = {{ $vat_rate }};
        var grams_per_ounce_rate = {{ $grams_per_ounce_rate }};
        // Rate (Ounce) <-> Rate (g) use the plain 31.1035 with the exchange rate (TransactionMath::ozToG /
        // gToOz): with grams_per_ounce_rate the gram rate came out $/AED times too big.
        var grams_per_ounce = {{ (float) $grams_per_ounce }};


        if( $(this).attr("id") == "metalgrate" ){

          var metalozrate = ( $(this).val().replace(/,/g,'') * grams_per_ounce )   /  $('#metalexchangerate').val().replace(/,/g,'');
          AutoNumeric.getAutoNumericElement('#metalozrate').set(metalozrate);

        }else if( $(this).attr("id") == "metalozrate"){
          var metalgrate = ( $(this).val().replace(/,/g,'') / grams_per_ounce )   * $('#metalexchangerate').val().replace(/,/g,'');
          AutoNumeric.getAutoNumericElement('#metalgrate').set(metalgrate);
        }

        $('#table').find('tbody').each(function () {   // the item rows only: a stray <tbody> (the Suggest Price modal, the payments table) has no .pid, and the row's AutoNumeric
        // lookup then returns null and throws, aborting the whole recalculation


              var tbody = $(this);
              var rowcount = tbody.find(".pid").attr("id");



              if($('#salesreturntax').val() == 2 || tbody.find(".ptaxable").val() == 2){
                vat_rate = 0;
              }

              var totalmaking = tbody.find(".ptotalmaking").val().replace(/,/g,'');
              // the line prices at its karat's navbar rate when one is set (MetalRates),
                        // otherwise at this page's own pure-weight formula, unchanged
                        var metalvalue = window.ejKaratValue(tbody, ( tbody.find(".ppweight").val().replace(/,/g,'') / grams_per_ounce_rate ) * ( $('#metalozrate').val().replace(/,/g,'') ))


              var subtotal = (Number(totalmaking) + Number(metalvalue)) / Number($('#exchangerateentersalesreturn').val().replace(/,/g,''));
              var vat = (Number(totalmaking) / Number($('#exchangerateentersalesreturn').val().replace(/,/g,''))) * (vat_rate/100); // making in the document currency (FTA plan F4)
              var total = subtotal + vat;


              AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.psubtotal').set(subtotal);
              AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.pvat').set(vat);
              AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.ptotal').set(total);



            });

        });

      $(document).on('click','.btnremove', function(){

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

                  var tsubtotal = 0;

                  $(".psubtotal").each(function () {
                    tsubtotal =  Number(tsubtotal) + Number($(this).val().replace(/,/g,''));
                    });

                  var tvat = 0;

                  $(".pvat").each(function () {
                    tvat = Number(tvat) + Number($(this).val().replace(/,/g,''));
                    });

                  var ttotal = 0;

                  $(".ptotal").each(function () {
                    ttotal = Number(ttotal) + Number($(this).val().replace(/,/g,''));
                    });

                    ttotal = Number(ttotal) - Number ( $('#roundingamount').val().replace(/,/g,'') )




                    AutoNumeric.getAutoNumericElement('#totalquantityshow').set(tqty);
                    AutoNumeric.getAutoNumericElement('#totalgweightshow').set(tgweight);
                    AutoNumeric.getAutoNumericElement('#totalpweightshow').set(tpweight);


                    AutoNumeric.getAutoNumericElement('#subtotalamountshow').set(tsubtotal);
                    AutoNumeric.getAutoNumericElement('#vatamountshow').set(tvat);
                    AutoNumeric.getAutoNumericElement('#totalamountshow').set(ttotal);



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

    var goldrate = {{ fetchgoldrate() }};
      if (goldrate != 0){
        AutoNumeric.getAutoNumericElement('#metalozrate').set(goldrate);
        $('#metalozrate').change();

      }




    var party  = {{ (int) $party }};

    $(".party").data('selectize').setValue(party);
    $('.party').data('selectize').lock();

    var editcount = 0;


    $(".btnadd1").on('click' , function(e){

      $(this).attr("disabled", "disabled");

      $('.btnadd').trigger("click");
      var td = $(this).parent();

      editcount++;


      $('.pid'+editcount).data('selectize').setValue(td.find(".itemidadditemsalesreturn").val());
      AutoNumeric.getAutoNumericElement('.autonumericrow'+editcount+'.pqty').set(1);
      $('.ppreviousbarcode').val(td.find(".itemdetailsidadditemsalesreturn").val())
      $('.ppreviousinvoiceid').val(td.find(".invoiceidadditemsalesreturn").val())


      AutoNumeric.getAutoNumericElement('.autonumericweightrow'+editcount+'.pgweight').set(td.find(".gweightadditemsalesreturn").val());
      AutoNumeric.getAutoNumericElement('.autonumericweightrow'+editcount+'.ppweight').set(td.find(".pweightadditemsalesreturn").val());
      AutoNumeric.getAutoNumericElement('.autonumericamountrow'+editcount+'.ptotal').set(td.find(".totaladditemsalesreturn").val());
      $('.autonumericamountrow'+editcount+'.ptotal').trigger("change");







    })





});
</script>
@endpush
