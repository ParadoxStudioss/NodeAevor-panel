@extends('layouts.standalone')
@section('title', 'Provision a server')
@push('styles')
    <link rel="stylesheet" href="/nodeaevor/availability.css?v=1">
@endpush
@section('workspace')
<main class="na-work-page na-requests" id="workspace">
    <a href="/">Return to workspace</a>
    <header>
        <h1>Provision a server</h1>
        <p>Choose a configuration approved for your account. Allocation and installation settings are managed by your host.</p>
    </header>
    @if(session('status'))<p role="status" class="alert alert-info">{{ session('status') }}</p>@endif
    @if($errors->any())
        <div class="alert alert-danger" role="alert">
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif
    <section aria-labelledby="offers">
        <h2 id="offers">Available configurations</h2>
        <div class="na-offers">
            @forelse($offers as $id => $offer)
                <article>
                    <h3>{{ $offer['template']['name'] }}</h3>
                    <dl>
                        @foreach(['memory' => ['Memory', ' MiB'], 'disk' => ['Disk', ' MiB'], 'cpu' => ['CPU', '%']] as $key => $spec)
                            <div>
                                <dt>{{ $spec[0] }}</dt>
                                <dd>{{ $offer['template'][$key] == 0 ? 'Unlimited' : number_format($offer['template'][$key]) . $spec[1] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    <form method="POST" action="{{ route('nodeaevor.self-service.store') }}">
                        @csrf
                        <input type="hidden" name="request_id" value="{{ $token }}">
                        <input type="hidden" name="offer" value="{{ $id }}">
                        <label for="name-{{ $loop->index }}">Server name</label>
                        <input class="form-control" id="name-{{ $loop->index }}" name="name" maxlength="191"
                               value="{{ old('offer') === (string) $id && is_string(old('name')) ? old('name') : '' }}" required>
                        <label for="pw-{{ $loop->index }}">Current password</label>
                        <input class="form-control" id="pw-{{ $loop->index }}" name="current_password" type="password" autocomplete="current-password" required>
                        <label class="na-approve"><input type="checkbox" name="reviewed" value="1" required> I approve this configuration for my account.</label>
                        <button class="btn btn-primary">Provision server</button>
                    </form>
                </article>
            @empty
                <p>No configurations are available for this account. Contact your host to request access.</p>
            @endforelse
        </div>
    </section>
    <section aria-labelledby="requests">
        <h2 id="requests">Recent requests</h2>
        @if(count($history))
            <div class="na-history" tabindex="0" role="region" aria-labelledby="requests">
                <table class="table">
                    <thead><tr><th scope="col">Requested</th><th scope="col">Offer</th><th scope="col">State</th></tr></thead>
                    <tbody>
                        @foreach($history as $row)
                            <tr><td>{{ $row->created_at }}</td><td>{{ $row->offer }}</td><td>{{ $row->state }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p>No server requests yet.</p>
        @endif
    </section>
</main>
@endsection
