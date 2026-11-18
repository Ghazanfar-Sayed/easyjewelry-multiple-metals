{{-- FTA plan R1.4: Account Numbers (Pages\AccountcodesController; the panel's Accounts > Account Numbers shows the same). --}}
@extends('layouts.app')

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid"><h1>Account Numbers</h1></div>
    </section>

    <section class="content">
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Number accounts</h3>
        </div>
        <div class="card-body">
          <p class="text-muted">
            QuickBooks style: 1xxx assets, 2xxx liabilities, 3xxx equity, 4xxx income, 5xxx cost of sales, 6xxx expenses.
            Suggest numbers for the accounts that have none, check them, then confirm. Nothing changes until you confirm, and an
            account that has a number keeps it (change it in Edit Account).
          </p>

          @if (! $cannumber)
            <p class="mb-0"><i class="fas fa-lock text-muted"></i> Read only: numbering accounts needs the right to edit accounts (Roles: "Accounts &amp; Sub Accounts", Edit).</p>
          @elseif ($suggestions === null)
            <a href="{{ url('/accountcodes?suggest=1') }}" class="btn btn-primary"><i class="fas fa-magic"></i> Suggest numbers</a>
          @elseif ($suggestions === [])
            <p><b>Every account has a number.</b></p>
            <a href="{{ url('/accountcodes') }}" class="btn btn-default">Back</a>
          @else
            <form method="post" action="{{ url('/accountcodes') }}">
              @csrf
              <input type="hidden" name="action" value="number">
              <table class="table table-bordered table-sm">
                <thead><tr><th style="width:3rem"></th><th>Account</th><th>Type</th><th style="width:12rem">Number</th></tr></thead>
                <tbody>
                  @foreach ($suggestions as $row)
                    <tr>
                      <td class="text-center"><input type="checkbox" name="tick[]" value="{{ $row['id'] }}" checked></td>
                      <td>{{ $row['name'] }}</td>
                      <td>{{ $row['type'] }}</td>
                      <td><input type="text" class="form-control form-control-sm" name="code[{{ $row['id'] }}]" value="{{ $row['code'] }}" maxlength="20"></td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
              <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> Number the ticked accounts</button>
              <a href="{{ url('/accountcodes') }}" class="btn btn-default">Cancel</a>
            </form>
          @endif
        </div>
      </div>

      <div class="card">
        <div class="card-header">
          <h3 class="card-title">System accounts</h3>
        </div>
        <div class="card-body">
          <p class="text-muted">
            The accounts no table holds: VAT Payable, the sales and purchase lines, Round Off, and one control account per party
            type (the partner parties: Shareholders). The Trial Balance, the General Ledger and the FTA Audit File use these numbers
            as the account IDs.@unless ($isadmin) Only an administrator can change them.@endunless
          </p>
          <form method="post" action="{{ url('/accountcodes') }}">
            @csrf
            <input type="hidden" name="action" value="system">
            <table class="table table-bordered table-sm">
              <thead><tr><th>Account</th><th style="width:12rem">Number</th><th style="width:8rem">Default</th></tr></thead>
              <tbody>
                @foreach ($system as $key => $row)
                  <tr>
                    <td>{{ $row['label'] }}</td>
                    <td>
                      @if ($isadmin)
                        <input type="text" class="form-control form-control-sm" name="system[{{ $key }}]" value="{{ $row['code'] }}" maxlength="20" placeholder="{{ $row['default'] }}">
                      @else
                        <b>{{ $row['code'] }}</b>
                      @endif
                    </td>
                    <td class="text-muted">{{ $row['default'] }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
            @if ($isadmin)
              <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> Save</button>
              <small class="text-muted ml-2">Leave a number empty to go back to its default.</small>
            @endif
          </form>
        </div>
      </div>
    </section>
  </div>
@endsection
