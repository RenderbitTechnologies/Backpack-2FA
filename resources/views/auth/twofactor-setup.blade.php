@extends(backpack_view('blank'))

@section('content')
    <div class="container">
        <h3 class="mb-4">Set up Two-Factor Authentication</h3>

        <p>
            You will scan a QR code with an authenticator app, then enter the code that the app shows.
            Have the app ready before you start.
        </p>

        <form method="POST" action="{{ route('two-factor.setup') }}">
            @csrf
            <button type="submit" class="btn btn-primary">Start setup</button>
        </form>
    </div>
@endsection
