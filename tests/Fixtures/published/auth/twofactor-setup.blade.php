@extends(backpack_view('blank'))

@section('content')
    @if ($required)
        <div>Your account must use 2FA. Set it up to continue.</div>
    @endif
    <form method="POST" action="{{ route('two-factor.setup') }}">
        @csrf
        <button type="submit">Published: Start setup</button>
    </form>
@endsection
