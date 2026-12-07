{{-- Edit a Purchase Fixing voucher (new, no legacy file) --}}
@extends('layouts.app')
{{-- the global view composer overwrites $branch with the session branch; restore the page's branch --}}
@php($branch = $pagebranch)

@section('content')
<form type="action" method="post" action="{{ url('/editpurchasefixing?id='.$id) }}">
@csrf
<input type="hidden" name="purchasedocnumber" value="{{ $docnumber }}">
<input type="hidden" name="purchasefixingbranch" value="{{ $branch }}">

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Fixing &amp; Premium</h1>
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
              <h3 class="card-title">Edit Fixing &amp; Premium</h3>
            </div>
            <div class="col-md-8">
            </div>
            <div class="col-md-2">
              <h3 class="card-title" style="float:right"><b><span class="branchnamepurchasefixing">{{ fetchbranchname($branch) }}</span></b></h3>
            </div>
          </div>
        </div>

        @include('pages.partials.purchasefixing-form', ['pfMode' => 'edit'])

        <div class="card-footer">
        <button type="submit" class="btn btn-success btn-flat" id="saveeditpurchasefixing" name="saveeditpurchasefixing" value="1" style="float:right">Save</button>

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
