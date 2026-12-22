@extends(backpack_view('blank'))

@php use Renderbit\Backpack2fa\Text; @endphp

@section('content')
    <div class="container">
        <h3 class="mb-4">{{ Text::get('setup.title') }}</h3>

        @if ($required)
            <div class="alert alert-info">{{ Text::get('setup.required') }}</div>
        @endif

        <p>{{ Text::get('setup.intro') }}</p>

        <form method="POST" action="{{ route('two-factor.setup') }}">
            @csrf
            <button type="submit" class="btn btn-primary">{{ Text::get('setup.start') }}</button>
        </form>
    </div>
@endsection
