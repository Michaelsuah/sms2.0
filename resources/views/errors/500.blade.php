@extends('errors.layout')
@section('icon', 'triangle-alert')
@section('title', 'Something went wrong')
@section('message')
    <p>We could not finish what you asked for. Nothing you entered was shared.</p>
    @if (! empty($reference))
        <p>The problem has been recorded. Please try again in a few minutes. If it keeps happening, contact support and give them the reference number below.</p>
        <p class="reference">Reference number: <strong>{{ $reference }}</strong></p>
    @else
        <p>Please try again in a few minutes. If it keeps happening, contact support.</p>
    @endif
@endsection
