{{-- Feature not active / read-only (§8.7.3, §8.7.4). Plain language (§30.3); no module data is shown. --}}
@extends('errors.layout')
@section('title', $readOnly ? 'This part is read-only' : 'This part is not active')
@section('message')
    @if ($readOnly)
        <p>This part of the system is read-only for your school. You can still view, print and export your records, but you cannot add or change anything.</p>
    @else
        <p>This part of the system is not active for your school. Your school's records are kept safe and are not deleted.</p>
    @endif
    <p>If your school needs it, ask your school administrator. They can send a request to AfroLandTech.</p>
@endsection
