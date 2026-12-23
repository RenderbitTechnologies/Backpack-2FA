@extends(backpack_view('blank'))

@section('content')
    <h3>Published: {{ __('Two-Factor Authentication') }}</h3>
    @if (session('status'))
        <div>{{ session('status') }}</div>
    @endif
    @if (!$enabled)
        <button type="submit">Enable 2FA</button>
    @endif
@endsection
