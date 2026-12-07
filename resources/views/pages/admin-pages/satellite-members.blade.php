@extends('layouts.member')

@section('title', 'Satellite Members')

@section('content')

<div class="ws-page">

    <header class="ws-head">
        <div>
            <span class="ws-head-kicker">Masterlist · Satellite</span>
            <h1>Satellite Members</h1>
            <p>File a satellite membership, then approve its activation to book the membership fee, the satellite fee and its free members.</p>
        </div>

        <div class="ws-head-side">
            <span class="ws-head-pill">RoleID 12 · Satellite Member</span>
        </div>
    </header>

    <section class="ws-panel report-settings-main-card">
        <livewire:admin-pages.satellite-members.satellite-member-application />
    </section>

    {{-- Shared modals used by the satellite table's action buttons --}}
    <livewire:view-member-modal />
    <livewire:components.beneficiary-modal />
    <livewire:components.withdrawal-modal />

</div>

@endsection
