{{-- Port of exchangemetal.php --}}
@extends('layouts.app')
{{-- The global '*' view composer overwrites $branch with Legacy::branch(); restore the page's ?branch value --}}
@php($branch = $pagebranch ?? $branch)

{{--
  Legacy DOM order was <form> → modals/modalentersubdetails.php → page content → </form>:
  the modal holds the "saveexchangemetal" submit button and the dproductid[]/dgweight[]... inputs,
  so the form is opened in the 'modals' stack (rendered right before the content) and closed at
  the end of the content section.
--}}
@push('modals')
<form type="action" method="post"  action="{{ url('/exchangemetal?branch='.$branch) }}" >
@csrf
@include('modals.modalentersubdetails')
@endpush

@section('content')

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Metal Exchanges</h1>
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
            <h3 class="card-title">Exchange Metal</h3>
          </div>

          <div class="col-md-8"></div>

          <div class="col-md-2">
            <h3 class="card-title" style="float:right"><b><span class="branchnameexchangemetal">{{ fetchbranchname($branch) }}</span></b></h3>
            <input style="display:none" name="exchangemetalbranch" value="{{ $branch }}"/>
          </div>

        </div>



        </div>

        <div class="card-body">

        <div class="row">

          <div class="col-md-4">
            <label>Exchange #</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="exchangenumber" id="exchangenumber"  value="{{ $rowexchangeid->Auto_increment ?? '' }}" autocomplete="off" readonly>
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-list-ol" style="color:black"></i></span>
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

          <div class="col-md-4">
               <label>Memo</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                      <input type="text" class="form-control" name="memo" id="memo"  value="" autocomplete="off" >
                        <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-print" style="color:black"></i></span>
                      </div>
              </div>
          </div>
          </div>


       <br>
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
            <th>Type</th>


            <th>
                <!--<a  class="btn btn-success btnadd" name="add" role="button" style="width:100%"><i   class="fas fa-plus"></i></a>-->
            </th>
          </thead>

        </table>

        <a  class="btn btn-success  btnadd" name="add" role="button" style="float:right;margin:0.1%;"><i   class="fas fa-plus"></i></a>

<a  class="btn btn-warning  btnaddduplicate" name="add" role="button" style="float:right;margin:0.1%;"><i   class="fas fa-copy"></i></a>





        <br>
        <br>


           <div class="row">
        <div class="col-md-4">
          <label>Total Making In</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount"  id="totalmakingin"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>{{ fetchcurrencyabb(1) }}</b></span>
                  </div>
          </div>
</br>
          <label>Total Making Out</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericamount"  id="totalmakingout"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>{{ fetchcurrencyabb(1) }}</b></span>
                  </div>
          </div>
</div>

        <div class="col-md-4">
          <label>Total Gross Weight In</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericweight"  id="totalgweightin"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>Pcs</b></span>
                  </div>
          </div>
</br>
          <label>Total Gross Weight Out</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericweight"  id="totalgweightout"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>

          </div>


          <div class="col-md-4">
          <label>Total Pure Weight In</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericweight"  id="totalpweightin"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>
          </br>

          <label>Total Pure Weight Out</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control autonumericweight"  id="totalpweightout"    autocomplete="off" readonly>
                  <div class="input-group-append">
                  <span class="input-group-text"><b>g</b></span>
                  </div>
          </div>
          </div>

</div>

        </div>
        <!-- /.card-body -->

        <div class="card-footer">
        {{-- PORT-ERA ADDITION: Save & Close / Save & New in place of the legacy Next. Both still go "next":
             with a barcodeable item the piece-details modal opens (its Save & Close / Save & New save,
             the one chosen here has the focus), otherwise the chosen one of the modal is clicked at once.
             data-after-save + .save-buttons: partials/save-buttons fills after_save and maps Ctrl+S / Ctrl+Shift+S. --}}
        <span class="save-buttons" style="float:right">
        <button type="button" class="btn btn-primary btn-flat nextopenentersubdetails" id="nextopenentersubdetails" name="nextopenentersubdetails" data-after-save="{{ \App\Support\SaveAndNew::CLOSE }}" title="Save and go on to the tags / list (Ctrl+S)" disabled>Save &amp; Close</button>
        <button type="button" class="btn btn-success btn-flat nextopenentersubdetails" id="nextopenentersubdetails_new" data-after-save="{{ \App\Support\SaveAndNew::NEW }}" title="Save and open a new empty exchange (Ctrl+Shift+S)" disabled>Save &amp; New</button>
        </span>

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


  var branch = {{ (int) $branch }};

  if(branch == 0){

  $('#togopagemodalchoosebranch').val("{{ url('/exchangemetal') }}?branch=");


      $('#choosebranchmodal').modal({
              backdrop: 'static',
              keyboard: false
          });



}


      // PORT-ERA ADDITION: the footer's Save & New runs the legacy Next (#nextopenentersubdetails, whose
      // handlers in modals/modalentersubdetails build the piece rows) with the "new" choice.
      var exchangeaftersave = '{{ \App\Support\SaveAndNew::CLOSE }}';

      $('#nextopenentersubdetails_new').on('click', function() {
        exchangeaftersave = '{{ \App\Support\SaveAndNew::NEW }}';
        $('#nextopenentersubdetails').triggerHandler('click');
      });

      $('#nextopenentersubdetails').on('click', function(e) {

        if (e.originalEvent) { // a real click (or Ctrl+S) on Save & Close, not the Save & New above
          exchangeaftersave = '{{ \App\Support\SaveAndNew::CLOSE }}';
        }
        var savebutton = exchangeaftersave === '{{ \App\Support\SaveAndNew::NEW }}' ? '#saveexchangemetal_new' : '#saveexchangemetal';

        var barcodeablecount = 0;

         $('.pbarcodeable').each(function () {
            if ($(this).val() == 1){
                barcodeablecount++;
            }
        });


        if(barcodeablecount > 0){
            $('#entersubdetailsmodal').one('shown.bs.modal', function () { $(savebutton).trigger('focus'); });
            $('#entersubdetailsmodal').modal({
            backdrop: 'static',
            keyboard: false
            });
        }else{
            $(savebutton).click();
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
            html+='<td><select class="form-control pid pid'+count+' " name="productdetailsid[]" id="'+count+'"  style="width:100%"  required><option value="" disabled selected>Select Item</option>{!! getavailableitems($branch, 1) !!}</select></td>';
            html+='<td><input type="text" class="form-control  pdesc " name="productdesc[]" autocomplete="off" placeholder="Description" required ></td>';
            html+='<td><input type="text"   class="form-control  ppurity autonumericweightrow'+count+' " name="productpurity[]" autocomplete="off" placeholder="Purity"  required ></td>';
            html+='<td><input type="text" class="form-control  pqty   autonumericrow'+count+' " name="productqty[]" autocomplete="off" placeholder="Quantity" min="0"  required ></td>';
            html+='<td><input type="text"   class="form-control  pgweight autonumericweightrow'+count+'" name="productgweight[]" autocomplete="off" placeholder="Gross Weight"  required ></td>';
            html+='<td><input type="text"   class="form-control ppweight autonumericweightrow'+count+'" name="productpweight[]" autocomplete="off" placeholder="Pure Weight"   readonly></td>';
            html+='<td class="border"><input type="text"   class="form-control  punitmaking autonumericamountrow'+count+'" name="productunitmaking[]" autocomplete="off" placeholder="Unit Making"  required > </td>';
            html+='<td class="border"><input type="text"   class="form-control  ptotalmaking autonumericamountrow'+count+'" name="producttotalmaking[]" autocomplete="off" placeholder="Total Making"   required ></td>';
            html+='<td><select class="form-control exchangetype" name="exchangetype[]" required><option value="" selected disabled>Select Type</option><option value="1">From</option><option value="2">To</option></select><input style="display:none"  class="pidreal" name="item_id[]"/><input style="display:none" class="pbarcodeable" name="productbarcodeable[]"></td>';
            html+='<td><a  class="btn btn-danger btnremove" name="remove" role="button" style="width:100%;height:100%"><i class="fas fa-trash"></i></a></td>';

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
              var text = $(this).children("option:selected" ).text();

              var duplicatecount = 0;


              $(".pid").each(function () {


                var thistbody=$(this).parent().parent().parent();


                  if($(this).val() == pid && thistbody.find('.pbarcodeable').val() == 1){
                    if(text[0] != '.' && text[text.length- 1]!= '.'){
                      duplicatecount++;

                    }
                  }

                });

              if(duplicatecount > 0){
                    $('.pid'+rowcount).data('selectize').setValue('',false);
                    swal("Please try again !", "Item Already Selected", "error");
                    return;
                }

              $('.pid'+rowcount).data('selectize').lock();




              if( text[0] == '*' && text[text.length- 1]== '*'){

                var ptype = 7;
                $.ajax({


                      url:"{{ url('/ajax/ajaxedit') }}",
                      method:"get",
                      data:{id:pid,type:ptype},
                      success:function(data){

                        tbody.find('.pdesc').val(data['description']);
                        AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppurity').set(data['actual_purity']);
                        tbody.find('.ppurity').trigger("change");
                        tbody.find('.ptaxable').val(data['taxable']);
                        tbody.find('.pidreal').val(data['id']);
                        tbody.find('.pbarcodeable').val(2);



                      }

                  });

              }else if(text[0] == '.' && text[text.length- 1]== '.'){

                        var ptype = 7;
                        $.ajax({


                              url:"{{ url('/ajax/ajaxedit') }}",
                              method:"get",
                              data:{id:pid,type:ptype},
                              success:function(data){

                                tbody.find('.pdesc').val(data['description']);
                                AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppurity').set(data['actual_purity']);
                                tbody.find('.ppurity').trigger("change");
                                tbody.find('.ptaxable').val(data['taxable']);
                                tbody.find('.pidreal').val(data['id']);
                                tbody.find('.pbarcodeable').val(1);
                                tbody.find('.exchangetype').val(2);
                                tbody.find('.exchangetype').attr("readonly",true);
                                tbody.find('.exchangetype').attr("tabindex","-1");
                                tbody.find('.exchangetype').css("pointer-events","none");
                                AutoNumeric.getAutoNumericElement('.autonumericrow'+rowcount+'.pqty').update({minimumValue: 1});




                              }

                          });

              }else{

                var ptype = 8;
                $.ajax({


                      url:"{{ url('/ajax/ajaxedit') }}",
                      method:"get",
                      data:{id:pid,type:ptype},
                      success:function(data){

                        tbody.find('.pdesc').val(data['description']);
                        AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppurity').set(data['purity']);
                        AutoNumeric.getAutoNumericElement('.autonumericrow'+rowcount+'.pqty').set(1);
                        AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.pgweight').set(data['gweight']);
                        AutoNumeric.getAutoNumericElement('.autonumericweightrow'+rowcount+'.ppweight').set(data['pweight']);
                        tbody.find('.ptaxable').val(data['taxable']);
                        tbody.find('.pidreal').val(data['item_id']);
                        AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.punitmaking').set(data['unitmaking']);
                        AutoNumeric.getAutoNumericElement('.autonumericamountrow'+rowcount+'.ptotalmaking').set(data['unitmaking'] * data['gweight'] );
                        tbody.find('.pbarcodeable').val(1);
                        tbody.find('.exchangetype').val(1);
                        tbody.find('.exchangetype').attr("readonly",true);
                        tbody.find('.exchangetype').attr("tabindex","-1");
                        tbody.find('.exchangetype').css("pointer-events","none");



                        tbody.find('input').attr("readonly",true);

                      }

                  })
              }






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

          function validatebutton(){

                var from = 0;
                var to = 0;

                $('#table').find('tbody').each(function () {   // the item rows only: a stray <tbody> (the Suggest Price modal, the payments table) has no .pid, and the row's AutoNumeric
                // lookup then returns null and throws, aborting the whole recalculation

                        if( $(this).find('.exchangetype').val() == 1){
                          from++;
                        }else if ($(this).find('.exchangetype').val() == 2){
                          to++;
                        }
                });

                if(from > 0 && to > 0){

                  $('.nextopenentersubdetails').attr("disabled",false); // PORT-ERA: both Save & Close and Save & New

                }else{
                  $('.nextopenentersubdetails').attr("disabled","disabled");

                }

              setTimeout(validatebutton, 500);
            }

      validatebutton();




      function totalcalc() {

        var totaling = 0;
        var totaloutg = 0;

        $(".pgweight").each(function () {

          var tbody = $(this).parent().parent().parent();

          if (tbody.find(".exchangetype").val() == 2){
            totaling = Number(totaling) + Number($(this).val().replace(/,/g,''));
          }else if (tbody.find(".exchangetype").val() == 1){
            totaloutg = Number(totaloutg) + Number($(this).val().replace(/,/g,''));
          }

        });


        var totalinp = 0;
        var totaloutp = 0;

        $(".ppweight").each(function () {

          var tbody = $(this).parent().parent().parent();

          if (tbody.find(".exchangetype").val() == 2){
            totalinp = Number(totalinp) + Number($(this).val().replace(/,/g,''));
          }else if (tbody.find(".exchangetype").val() == 1){
            totaloutp = Number(totaloutp) + Number($(this).val().replace(/,/g,''));
          }

        });


        var totalinm = 0;
        var totaloutm = 0;

        $(".ptotalmaking").each(function () {

          var tbody = $(this).parent().parent().parent();

          if (tbody.find(".exchangetype").val() == 2){
            totalinm = Number(totalinm) + Number($(this).val().replace(/,/g,''));
          }else if (tbody.find(".exchangetype").val() == 1){
            totaloutm = Number(totaloutm) + Number($(this).val().replace(/,/g,''));
          }

        });


        AutoNumeric.getAutoNumericElement('#totalmakingin').set(totalinm);
        AutoNumeric.getAutoNumericElement('#totalmakingout').set(totaloutm);

        AutoNumeric.getAutoNumericElement('#totalgweightin').set(totaling);
        AutoNumeric.getAutoNumericElement('#totalgweightout').set(totaloutg);

        AutoNumeric.getAutoNumericElement('#totalpweightin').set(totalinp);
        AutoNumeric.getAutoNumericElement('#totalpweightout').set(totaloutp);





          setTimeout(totalcalc, 500);

        }

        totalcalc();





});
</script>
@endpush
