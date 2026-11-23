{{-- FTA plan F18: the forced password change (Auth\ChangePasswordController; posts to the classic change-password handler). --}}
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title> Change password | {{ $company_name }} </title>
  @include('partials.cdns')
</head>
<body class="hold-transition login-page">
@include('partials.preloader')

<div class="login-box">
  <div class="login-logo">
    <img src="{{ asset('assets/logo/'.$widelogopicid.'.png') }}" width="65%" />
  </div>
  <div class="card">
    <div class="card-body login-card-body">
      <p class="login-box-msg"><b>Change your password</b><br>{{ $reason }}</p>

      <form method="post" action="{{ url('/modals/modalchangepassword') }}">
        @csrf
        <input type="hidden" name="forced" value="1">
        <div class="form-group">
          <label>Current password</label>
          <input type="password" class="form-control" name="txtoldpass" autocomplete="current-password" required>
        </div>
        <div class="form-group">
          <label>New password</label>
          <input type="password" class="form-control" name="txtnewpass" autocomplete="new-password" required>
          <small class="form-text text-muted">{{ $rules }}</small>
        </div>
        <div class="form-group">
          <label>Confirm new password</label>
          <input type="password" class="form-control" name="txtconfpass" autocomplete="new-password" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block" name="btnupdatepassword">Change password</button>
      </form>

      <p class="mt-3 mb-0 text-center"><a href="{{ url('/signout') }}">Sign out</a></p>
    </div>
  </div>
</div>
@include('partials.swal')
</body>
</html>
