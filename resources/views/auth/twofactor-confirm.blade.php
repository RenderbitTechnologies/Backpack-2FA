@extends(backpack_view('blank'))

@section('content')
    <div class="container">
        <h3 class="mb-4">Set up Two-Factor Authentication</h3>

        @if ($required)
            <div class="alert alert-info">Your account must use 2FA. Set it up to continue.</div>
        @endif

        <div class="row mb-3">
            <!-- QR Code Card -->
            <div class="col-md-6 mb-3">
                <div class="card p-3 h-100">
                    <h5>1. Scan this QR code with your authenticator app</h5>
                    <div id="two-factor-qr-code">{!! $qrCode !!}</div>
                    <p class="mt-3 mb-1">
                        On your phone? <a id="two-factor-link" href="{{ $setupUrl }}">Open your authenticator app</a>
                    </p>
                    <p class="mb-0">
                        Or copy this key into the app:<br>
                        <!-- One click selects the whole key. -->
                        <code id="two-factor-key"
                              style="-webkit-user-select: all; user-select: all; word-break: break-all">{{ $secret }}</code>
                    </p>
                    <p class="mt-3 mb-0">
                        You can use any TOTP app, such as Google Authenticator, Microsoft Authenticator or Authy.
                    </p>
                </div>
            </div>

            <!-- First Code Card -->
            <div class="col-md-6 mb-3">
                <div class="card p-3 h-100">
                    <h5>2. Enter the code that the app shows</h5>
                    <form method="POST" action="{{ route('two-factor.setup.confirm') }}" autocomplete="off">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label" for="code">{{ __('Authenticator Code') }}</label>
                            <input type="text"
                                   name="code"
                                   id="code"
                                   class="form-control {{ $errors->has('code') ? 'is-invalid' : '' }}"
                                   placeholder="Enter 6-digit code"
                                   inputmode="numeric"
                                   autocomplete="one-time-code"
                                   required
                                   autofocus>
                            @if ($errors->has('code'))
                                <div class="invalid-feedback">{{ $errors->first('code') }}</div>
                            @endif
                        </div>
                        <button type="submit" class="btn btn-primary">Turn on 2FA</button>
                    </form>
                    <p class="mt-3 mb-0">2FA stays off until you enter a correct code.</p>
                </div>
            </div>
        </div>

        <!-- Cancel this setup -->
        <form method="POST" action="{{ route('twofactor.cancel') }}">
            @csrf
            <button type="submit" class="btn btn-link p-0">Cancel</button>
        </form>
    </div>
@endsection
