{{-- Only some themes have an "auth" layout. The others use "plain" for their login page. --}}
@extendsFirst([
    config('backpack.ui.view_namespace').'layouts.auth',
    config('backpack.ui.view_namespace').'layouts.plain',
    backpack_theme_config('view_namespace_fallback').'layouts.auth',
    backpack_theme_config('view_namespace_fallback').'layouts.plain',
])

@section('content')
    <div class="page page-center">
        <div class="container container-normal py-4">
            <div class="row align-items-center g-4">
                @if(view()->exists('svg.login-illustration'))
                    <div class="col-lg d-none d-lg-block">
                        @include('svg.login-illustration')
                    </div>
                @endif

                <div @class([
                    'col-lg' => view()->exists('svg.login-illustration'),
                    'col-md-8 col-lg-6 mx-auto' => !view()->exists('svg.login-illustration'),
                ])>
                    <div class="container-tight">
                        <div class="text-center mb-4 display-6 auth-logo-container">
                            {!! backpack_theme_config('project_logo') !!}
                        </div>
                        <div class="card card-md">
                            <div class="pt-0">
                                <div class="login-box">
                                    <div class="card shadow-sm border-0">
                                        <div class="card-body login-card-body">

                                            <h2 class="h2 text-center my-4">{{ __('Two-Factor Authentication') }}</h2>
                                            <p class="text-muted text-center mb-4">Please enter your authentication code
                                                to continue.</p>

                                            <form method="POST" action="{{ url('two-factor-challenge') }}"
                                                  autocomplete="off" novalidate>
                                                @csrf

                                                {{-- Authenticator Code --}}
                                                <div class="mb-3">
                                                    <label class="form-label"
                                                           for="code">{{ __('Authenticator Code') }}</label>
                                                    <div class="input-group input-group-flat">
                            <span class="input-group-text p-0 px-2">
                                <i class="la la-shield-alt"></i>
                            </span>
                                                        <input type="text"
                                                               name="code"
                                                               id="code"
                                                               value="{{ old('code') }}"
                                                               class="form-control {{ $errors->has('code') ? 'is-invalid' : '' }}"
                                                               placeholder="Enter 6-digit code"
                                                               autofocus
                                                               autocomplete="one-time-code">
                                                    </div>
                                                    @if ($errors->has('code'))
                                                        <div class="invalid-feedback">{{ $errors->first('code') }}</div>
                                                    @endif
                                                </div>
                                                    <div class="text-center text-muted my-3">
                                                        <span>— OR —</span>
                                                    </div>
                                                    {{-- Recovery Code --}}
                                                    <div class="mb-3">
                                                        <label class="form-label"
                                                               for="recovery_code">{{ __('Recovery Code') }}</label>
                                                        <div class="input-group input-group-flat">
                                                        <span class="input-group-text p-0 px-2">
                                                            <i class="la la-key"></i>
                                                        </span>
                                                            <input type="text"
                                                                   name="recovery_code"
                                                                   id="recovery_code"
                                                                   value="{{ old('recovery_code') }}"
                                                                   class="form-control {{ $errors->has('recovery_code') ? 'is-invalid' : '' }}"
                                                                   placeholder="Enter recovery code"
                                                                   autocomplete="off">
                                                        </div>
                                                        @if ($errors->has('recovery_code'))
                                                            <div
                                                                class="invalid-feedback">{{ $errors->first('recovery_code') }}</div>
                                                        @endif
                                                    </div>

                                                    {{-- Error Message --}}
                                                    @if ($errors->any() && !$errors->has('code') && !$errors->has('recovery_code'))
                                                        <div
                                                            class="alert alert-danger d-flex align-items-center mt-3 mb-3"
                                                            role="alert">
                                                            <i class="la la-exclamation-circle me-2"></i>
                                                            <div>{{ $errors->first() }}</div>
                                                        </div>
                                                    @endif

                                                {{-- Verify Button --}}
                                                <div class="form-footer">
                                                    <button type="submit" class="btn btn-primary w-100">
                                                        <i class="la la-check-circle me-1"></i> {{ __('Verify') }}
                                                    </button>
                                                </div>
                                            </form>
                                            <div class="text-center mt-3">
                                                    <a href="{{ route('backpack.auth.logout') }}" class="text-muted small">
                                                        <i class="la la-sign-out-alt me-1"></i> {{ __('Back to Login') }}
                                                    </a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
