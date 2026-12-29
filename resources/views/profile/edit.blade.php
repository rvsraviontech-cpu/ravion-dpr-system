@extends('layouts.app')

@section('title', 'Profile')

@section('content')

<x-rds.page-header title="Profile" subtitle="Your name, email and password." />

{{-- Accounts are closed by an administrator, so there is no delete option here. --}}
<div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
    <x-rds.card>
        @include('profile.partials.update-profile-information-form')
    </x-rds.card>

    <x-rds.card>
        @include('profile.partials.update-password-form')
    </x-rds.card>
</div>

@endsection
