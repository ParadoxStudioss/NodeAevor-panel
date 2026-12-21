@extends('layouts.admin')
@section('title')Node enrollment@endsection
@section('content-header')<h1>Node #{{ $node }} enrollment</h1>@endsection
@section('content')<p><a href="{{ route('admin.nodeaevor.infrastructure') }}">Return to infrastructure</a></p>@if($token)<p>This single-use token expires in ten minutes. It is scoped to this node. Use the paired Wings <code>configure</code> command and enter it at the private token prompt. It will not be shown again.</p><pre>{{ $token }}</pre><p>If delivery fails, revoke or issue a new token. Never share daemon configuration. Revoking an enrollment token does not rotate credentials already delivered.</p>@else<p>Outstanding enrollment tokens revoked. Existing daemon credentials are unchanged.</p>@endif@endsection
