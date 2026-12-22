@extends(backpack_view('blank'))

@php use Renderbit\Backpack2fa\Text; @endphp

@section('content')
    <div class="container">
        <h3 class="mb-4">{{ Text::get('settings.title') }}</h3>

        @if (session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        <div class="row mb-3">
            <!-- Popular TOTP Apps Card -->
            <div class="col-md-12 mb-3">
                <div class="card p-3 h-100">
                    <h5>{{ Text::get('settings.apps') }}</h5>
                    <p>{{ Text::get('settings.apps_intro') }}</p>
                    <ul>
                        <li>
                            <strong>Google Authenticator</strong> -
                            <a href="https://apps.apple.com/app/google-authenticator/id388497605" target="_blank">iOS</a>
                            |
                            <a href="https://play.google.com/store/apps/details?id=com.google.android.apps.authenticator2"
                               target="_blank">Android</a>
                        </li>
                        <li>
                            <strong>Authy</strong> -
                            <a href="https://apps.apple.com/app/authy/id494168017" target="_blank">iOS</a> |
                            <a href="https://play.google.com/store/apps/details?id=com.authy.authy" target="_blank">Android</a>
                        </li>
                        <li>
                            <strong>Microsoft Authenticator</strong> -
                            <a href="https://apps.apple.com/app/microsoft-authenticator/id983156458"
                               target="_blank">iOS</a> |
                            <a href="https://play.google.com/store/apps/details?id=com.azure.authenticator"
                               target="_blank">Android</a>
                        </li>
                        <li>
                            <strong>LastPass Authenticator</strong> -
                            <a href="https://apps.apple.com/app/lastpass-authenticator/id1079110004"
                               target="_blank">iOS</a> |
                            <a href="https://play.google.com/store/apps/details?id=com.lastpass.authenticator"
                               target="_blank">Android</a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
        @if (!$enabled)
            <form action="{{ route('admin.twofactor.enable') }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-primary">{{ Text::get('settings.enable') }}</button>
            </form>
        @else
            <!-- Recovery codes and disabling: each action needs the current password -->
            <form method="POST" action="{{ route('admin.twofactor.download') }}" id="two-factor-actions" class="card p-3 mb-3">
                @csrf
                <h5>{{ Text::get('settings.manage') }}</h5>
                <div class="mb-3">
                    <label class="form-label" for="current_password">{{ Text::get('settings.current_password') }}</label>
                    <input type="password"
                           name="current_password"
                           id="current_password"
                           class="form-control {{ $errors->has('current_password') ? 'is-invalid' : '' }}"
                           autocomplete="off"
                           required>
                    @if ($errors->has('current_password'))
                        <div class="invalid-feedback">{{ $errors->first('current_password') }}</div>
                    @endif
                </div>
                <div>
                    <button type="submit"
                            class="btn btn-success"
                            formaction="{{ route('admin.twofactor.download') }}">{{ Text::get('settings.download') }}</button>
                    <button type="submit"
                            class="btn btn-outline-secondary"
                            formaction="{{ route('admin.twofactor.recovery') }}"
                            data-confirm="{{ Text::get('settings.regenerate_confirm') }}">{{ Text::get('settings.regenerate') }}</button>
                    <button type="submit"
                            class="btn btn-danger"
                            formaction="{{ route('admin.twofactor.disable') }}"
                            data-confirm="{{ Text::get('settings.disable_confirm') }}">{{ Text::get('settings.disable') }}</button>
                </div>
            </form>
            <script>
                document.getElementById('two-factor-actions').addEventListener('submit', function (event) {
                    var question = event.submitter && event.submitter.dataset.confirm;

                    if (question && !window.confirm(question)) {
                        event.preventDefault();
                        return;
                    }

                    // A download leaves the page open. Do not leave the password in it.
                    var form = this;
                    setTimeout(function () { form.reset(); });
                });
            </script>
        @endif
    </div>
@endsection
