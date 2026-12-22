@extends('emails.layout')

@section('content')
    <h1 style="margin:0 0 12px;font-size:20px;line-height:1.3;color:#18181b;">{{ $title }}</h1>
    <p style="margin:0 0 20px;font-size:15px;line-height:1.6;color:#3f3f46;">{{ $body }}</p>
    @if(!empty($actionUrl))
        <p style="margin:0;">
            <a href="{{ $actionUrl }}" style="display:inline-block;padding:10px 18px;background-color:{{ $accentColor }};color:#ffffff;text-decoration:none;border-radius:6px;font-weight:500;font-size:14px;">
                View details
            </a>
        </p>
    @endif
@endsection
