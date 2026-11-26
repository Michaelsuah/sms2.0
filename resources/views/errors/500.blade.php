@extends('errors.layout')
@section('title', 'Something went wrong')
@section('message')
    <p>We could not finish what you asked for. The problem has been recorded and nothing you entered was shared.</p>
    <p>Please try again in a few minutes. If it keeps happening, contact support and give them the reference number below.</p>
    @isset($reference)
        <p class="reference">Reference number: <strong>{{ $reference }}</strong></p>
    @endisset
@endsection
