{{-- Port-era: second sign-in step (App\Http\Controllers\Auth\TwoFactorController) --}}
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <title> Portal | {{ $company_name }} </title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  @include('partials.cdns')
</head>

<body class="hold-transition login-page">
@include('partials.preloader')
<div class="login-box">
  <div class="login-logo">
    <img src="{{ asset('assets/logo/'.$widelogopicid.'.png') }}" width="85%"/>
  </div>
  <div class="card">
    <div class="card-body login-card-body">
      <p class="login-box-msg mb-2"><b>Two-factor verification</b></p>
      <p class="text-center text-muted small mb-3">
        {{ $twofactoruser->username }} &middot; {{ $twofactoruser->useremail }}
      </p>

      @if (count($methods) > 1)
        <div class="btn-group btn-group-sm d-flex mb-3" role="group" aria-label="Verification method">
          @foreach ($methods as $key => $label)
            <a href="{{ url('/twofactor?method='.$key) }}"
               class="btn {{ $key === $method ? 'btn-primary' : 'btn-outline-primary' }} w-100">{{ $label }}</a>
          @endforeach
        </div>
      @endif

      <p class="small mb-3">
        @if ($method === 'app')
          Open your authenticator app and enter the 6-digit code for <b>{{ $company_name }}</b>.
        @elseif ($method === 'recovery')
          Enter one of the recovery codes you saved when you set up the authenticator app. Each code works once.
        @else
          We sent a 6-digit code to <b>{{ $twofactoruser->useremail }}</b>. It is valid for 4 minutes.
        @endif
      </p>

      <form action="{{ url('/twofactor') }}" method="post">
        @csrf
        <input type="hidden" name="method" value="{{ $method }}">
        <div class="input-group mb-3">
          @if ($method === 'recovery')
            <input type="text" class="form-control" placeholder="Recovery code" name="code"
                   autocomplete="off" autocapitalize="off" spellcheck="false" required autofocus>
          @else
            <input type="text" class="form-control text-center" placeholder="123456" name="code"
                   inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" required autofocus>
          @endif
          <div class="input-group-append">
            <div class="input-group-text">
              <span class="fas fa-shield-alt"></span>
            </div>
          </div>
        </div>
        <div class="row">
          <div class="col-8">
            <div class="icheck-primary">
              <input type="checkbox" name="trust_device" id="trust_device" value="1"/>
              <label for="trust_device" class="small">
                Remember this device for {{ $trustedDays }} days
              </label>
            </div>
          </div>
          <div class="col-4">
            <button type="submit" class="btn btn-primary btn-block">Verify</button>
          </div>
        </div>
      </form>

      @if ($method === 'email')
        <form action="{{ url('/twofactor/email') }}" method="post" class="mt-2 text-center">
          @csrf
          <button type="submit" class="btn btn-link btn-sm p-0">Send a new code</button>
        </form>
      @endif

      <p class="mt-3 mb-0 text-center">
        <a href="{{ url('/twofactor/cancel') }}">Cancel and go back</a>
      </p>
    </div>
  </div>
</div>
<br>
<div allign="right">
  <footer>
   <strong>Copyright &copy; <a href="{{ $website }}" >{{ $company_name }} </a>.</strong> All rights reserved.
  </footer>
</div>
@include('partials.swal')
</body>
</html>
