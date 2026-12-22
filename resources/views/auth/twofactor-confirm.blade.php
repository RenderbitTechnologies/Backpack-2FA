@extends(backpack_view('blank'))

@php use Renderbit\Backpack2fa\Text; @endphp

@section('content')
    <div class="container">
        <h3 class="mb-4">{{ Text::get('setup.title') }}</h3>

        @if ($required)
            <div class="alert alert-info">{{ Text::get('setup.required') }}</div>
        @endif

        <div class="row mb-3">
            <!-- QR Code Card -->
            <div class="col-md-6 mb-3">
                <div class="card p-3 h-100">
                    <h5>{{ Text::get('setup.scan') }}</h5>
                    <div id="two-factor-qr-code">{!! $qrCode !!}</div>
                    <p class="mt-3 mb-1">
                        {{ Text::get('setup.on_your_phone') }} <a id="two-factor-link" href="{{ $setupUrl }}">{{ Text::get('setup.open_app') }}</a>
                    </p>
                    <p class="mb-0">
                        {{ Text::get('setup.copy_key') }}<br>
                        <!-- One click selects the whole key. -->
                        <code id="two-factor-key"
                              style="-webkit-user-select: all; user-select: all; word-break: break-all">{{ $secret }}</code>
                    </p>
                    <p class="mt-3 mb-0">
                        {{ Text::get('setup.any_app') }}
                    </p>
                </div>
            </div>

            <!-- First Code Card -->
            <div class="col-md-6 mb-3">
                <div class="card p-3 h-100">
                    <h5>{{ Text::get('setup.enter_code') }}</h5>
                    <form method="POST" action="{{ route('two-factor.setup.confirm') }}" autocomplete="off">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label" for="code">{{ Text::get('code.label') }}</label>
                            <input type="text"
                                   name="code"
                                   id="code"
                                   class="form-control {{ $errors->has('code') ? 'is-invalid' : '' }}"
                                   placeholder="{{ Text::get('code.placeholder') }}"
                                   inputmode="numeric"
                                   autocomplete="one-time-code"
                                   required
                                   autofocus>
                            @if ($errors->has('code'))
                                <div class="invalid-feedback">{{ $errors->first('code') }}</div>
                            @endif
                        </div>
                        <button type="submit" class="btn btn-primary">{{ Text::get('setup.turn_on') }}</button>
                    </form>
                    <p class="mt-3 mb-0">{{ Text::get('setup.stays_off') }}</p>
                </div>
            </div>
        </div>

        <!-- Cancel this setup -->
        <form method="POST" action="{{ route('twofactor.cancel') }}">
            @csrf
            <button type="submit" class="btn btn-link p-0">{{ Text::get('setup.cancel') }}</button>
        </form>
    </div>
@endsection
