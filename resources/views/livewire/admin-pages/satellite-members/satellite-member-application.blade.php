<div>

    @php
        $in = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[var(--color-primary)]';
        $lbl = 'mb-1 block text-xs font-bold text-slate-700';
        $steps = [1 => 'Satellite Type', 2 => 'Information', 3 => 'Beneficiaries', 4 => 'Account'];
        $head = fn ($t, $s) => '<div class="rounded-xl bg-[var(--color-primary)] px-4 py-2.5 shadow-sm"><h3 class="text-xs font-bold uppercase tracking-wider text-white sm:text-sm">' . $t . '</h3><p class="mt-0.5 text-[10px] text-slate-200">' . $s . '</p></div>';
    @endphp

    {{-- ============================================================
         OVERVIEW STRIP
    ============================================================= --}}
    <div class="grid gap-4 sm:grid-cols-3">

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-[11px] font-bold uppercase tracking-[.14em] text-slate-500">Satellite packages</p>
            <p class="mt-2 text-3xl font-black text-slate-900">{{ $types->count() }}</p>
            <p class="mt-1 text-xs text-slate-500">from the satellite types table</p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-[11px] font-bold uppercase tracking-[.14em] text-slate-500">Satellite members</p>
            <p class="mt-2 text-3xl font-black text-slate-900">{{ $members->count() }}</p>
            <p class="mt-1 text-xs text-slate-500">RoleID 12 accounts</p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-[11px] font-bold uppercase tracking-[.14em] text-slate-500">Awaiting activation</p>
            <p class="mt-2 text-3xl font-black text-slate-900">
                {{ $members->filter(fn ($m) => $m->activations->firstWhere('status', 'Pending'))->count() }}
            </p>
            <p class="mt-1 text-xs text-slate-500">approve to release the package</p>
        </div>

    </div>

    {{-- ============================================================
         SATELLITE MEMBERS TABLE
    ============================================================= --}}
    <div class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">

        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50/70 px-5 py-4">
            <div>
                <h2 class="text-base font-black text-slate-900">Satellite members</h2>
                <p class="text-xs text-slate-500">RoleID 12 accounts, their activation state and package.</p>
            </div>

            <button type="button" wire:click="openApplication"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-[var(--color-primary)] px-4 py-2 text-sm font-bold text-white hover:opacity-90">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                Add satellite member
            </button>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-100 text-left text-[11px] font-black uppercase tracking-wide text-slate-600">
                    <tr>
                        <th class="px-4 py-3">Member</th>
                        <th class="px-4 py-3">Package</th>
                        <th class="px-4 py-3">Satellite ID</th>
                        <th class="px-4 py-3">Upline</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Activation</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($members as $member)
                        @php($activation = $member->activations->first())
                        <tr class="border-t border-slate-100">
                            <td class="px-4 py-3">
                                <p class="font-bold text-slate-900">
                                    {{ trim($member->firstname.' '.$member->middlename.' '.$member->lastname) }}
                                </p>
                                <p class="text-xs text-slate-500">{{ $member->username }}</p>
                            </td>
                            <td class="px-4 py-3">
                                @php($type = \App\Models\SatelliteType::find($member->satellite?->satellite_typeID))
                                <p class="font-semibold text-slate-800">{{ $type?->type_name ?? '—' }}</p>
                                <p class="text-xs text-slate-500">{{ $member->satellite?->satellite_name ?? '—' }}</p>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-600">
                                #{{ $member->SatelliteID }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-600">
                                {{ $member->uplineCode ?: '—' }}
                            </td>
                            <td class="px-4 py-3">
                                <span @class([
                                    'rounded-full px-2.5 py-1 text-[11px] font-bold',
                                    'bg-emerald-100 text-emerald-700' => strtolower((string) $member->status) === 'active',
                                    'bg-amber-100 text-amber-700' => strtolower((string) $member->status) !== 'active',
                                ])>{{ $member->status }}</span>
                            </td>
                            <td class="px-4 py-3">
                                @if ($activation)
                                    <span @class([
                                        'rounded-full px-2.5 py-1 text-[11px] font-bold',
                                        'bg-emerald-100 text-emerald-700' => $activation->status === 'Approved',
                                        'bg-amber-100 text-amber-700' => $activation->status === 'Pending',
                                        'bg-rose-100 text-rose-700' => $activation->status === 'Rejected',
                                    ])>{{ $activation->status }}</span>
                                    <p class="mt-1 text-xs text-slate-500">
                                        ₱{{ number_format((float) $activation->amount, 2) }}
                                    </p>
                                @else
                                    <span class="text-xs text-slate-400">Not activated</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex flex-wrap items-center justify-end gap-2">
                                    <button type="button"
                                            wire:click="openFreeMembers({{ $member->UserID }})"
                                            wire:loading.attr="disabled"
                                            title="See this satellite's free members"
                                            class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-bold text-slate-600 hover:bg-slate-50">
                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.36-1.86M17 20H7m10 0v-2c0-.66-.13-1.29-.36-1.86M7 20H2v-2a3 3 0 015.36-1.86M7 20v-2c0-.66.13-1.29.36-1.86m0 0a5 5 0 019.28 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                                        </svg>
                                        Free members
                                    </button>

                                    @if (! $activation)
                                        <button type="button"
                                                @click="SwalFlow.confirm({
                                                    title: 'Activate this satellite?',
                                                    html: 'A Pending activation for <b>₱{{ number_format((float) ($type?->amount ?? 0), 2) }}</b> will be booked for {{ $member->username }}.<br><br>Type <strong>ACTIVATE</strong> to confirm.',
                                                    icon: 'question',
                                                    requireConfirmWord: 'ACTIVATE',
                                                    inputPlaceholder: 'ACTIVATE',
                                                    confirmText: 'Yes, activate',
                                                    cancelText: 'Cancel',
                                                    loadingTitle: 'Booking activation...',
                                                    loadingText: 'Please wait.',
                                                }, () => $wire.activate({{ $member->UserID }}))"
                                                wire:loading.attr="disabled"
                                                class="rounded-lg bg-[var(--color-primary)] px-3 py-1.5 text-xs font-bold text-white hover:opacity-90">
                                            Activate
                                        </button>
                                    @elseif ($activation->status === 'Pending')
                                        <button type="button"
                                                wire:click="openReview({{ $member->UserID }})"
                                                wire:loading.attr="disabled"
                                                class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:opacity-90">
                                            Review &amp; approve
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-sm text-slate-500">
                                No satellite members yet. Use “Add satellite member” to create the first one.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ============================================================
         APPLICATION MODAL
    ============================================================= --}}
    @if ($showApplicationModal)
        {{-- Teleported to <body> so the page's topbar (z-900) and dock (z-9999)
             cannot sit on top of the modal inside .tf-app-main (z-60). --}}
        @teleport('body')
        <div wire:click.self="closeApplication"
             class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/70 p-3 backdrop-blur-sm sm:p-4">

            <div class="my-auto flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-2xl">

                {{-- HEADER + STEPPER --}}
                <div class="shrink-0 border-b border-slate-200 bg-white px-5 py-4 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-lg font-extrabold text-[var(--color-primary)] sm:text-xl">
                                Satellite Membership Application
                            </h2>
                            <p class="text-xs text-slate-500">
                                {{ $quote['type']?->type_name ?? 'Choose a package' }} &middot;
                                {{ $quote['free_members'] }} free members
                            </p>
                        </div>

                        <button type="button" wire:click="closeApplication" title="Close"
                                class="flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 font-bold text-slate-500 transition hover:bg-rose-100 hover:text-rose-600">
                            &#10005;
                        </button>
                    </div>

                    <div class="mt-4 flex items-center gap-2">
                        @foreach ($steps as $number => $label)
                            <div class="flex items-center gap-2 {{ $number < 4 ? 'flex-1' : '' }}">
                                <span @class([
                                    'flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                                    'bg-[var(--color-primary)] text-white' => $step >= $number,
                                    'bg-slate-100 text-slate-500' => $step < $number,
                                ])>
                                    {{ $step > $number ? '✓' : $number }}
                                </span>
                                <span @class([
                                    'hidden text-xs font-bold sm:block',
                                    'text-[var(--color-primary)]' => $step >= $number,
                                    'text-slate-400' => $step < $number,
                                ])>{{ $label }}</span>
                                @if ($number < 4)
                                    <div @class([
                                        'h-0.5 flex-1 rounded',
                                        'bg-[var(--color-primary)]' => $step > $number,
                                        'bg-slate-200' => $step <= $number,
                                    ])></div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>

                @if ($errors->any())
                    <div class="shrink-0 border-b border-rose-200 bg-rose-50 px-5 py-3 text-sm text-rose-700">
                        <ul class="list-inside list-disc space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-6">

                    {{-- ========== STEP 1: SATELLITE TYPE + DOWNLINE ========== --}}
                    @if ($step === 1)
                        <div class="space-y-7">

                            <div class="space-y-4">
                                {!! $head('Satellite Package', 'Pick the satellite type. Its price becomes the activation amount and its free members come with the package.') !!}

                                <div class="grid gap-3 pt-1 sm:grid-cols-3">
                                    @foreach ($types as $type)
                                        <label @class([
                                            'cursor-pointer rounded-xl border p-4 transition',
                                            'border-[var(--color-primary)] ring-2 ring-[var(--color-primary)]/20' => $satelliteTypeID === (int) $type->SatelliteTypeID,
                                            'border-slate-200 hover:border-slate-300' => $satelliteTypeID !== (int) $type->SatelliteTypeID,
                                        ])>
                                            <input type="radio" class="sr-only"
                                                   wire:model.live="satelliteTypeID"
                                                   value="{{ $type->SatelliteTypeID }}">

                                            <p class="text-sm font-black text-slate-900">{{ $type->type_name }}</p>
                                            <p class="mt-1 text-xl font-black text-[var(--color-primary)]">
                                                ₱{{ number_format((float) $type->amount, 2) }}
                                            </p>
                                            <p class="mt-1 text-xs text-slate-500">
                                                {{ $type->free_members }} free members
                                            </p>
                                            <p class="mt-0.5 text-[11px] font-mono text-slate-400">
                                                SatelliteID #{{ $type->SatelliteTypeID }}
                                            </p>
                                        </label>
                                    @endforeach
                                </div>

                                @error('satelliteTypeID')
                                    <p class="text-xs font-semibold text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="space-y-4">
                                {!! $head('Member to Under', 'The RoleID 5 / 6 / 7 manager this satellite goes under. Their referral code becomes the upline code.') !!}

                                <div class="grid gap-3 pt-1 sm:grid-cols-3">
                                    @forelse ($sponsors as $sponsor)
                                        <label @class([
                                            'cursor-pointer rounded-xl border p-4 transition',
                                            'border-[var(--color-primary)] ring-2 ring-[var(--color-primary)]/20' => $sponsorUserID === (int) $sponsor->UserID,
                                            'border-slate-200 hover:border-slate-300' => $sponsorUserID !== (int) $sponsor->UserID,
                                        ])>
                                            <input type="radio" class="sr-only"
                                                   wire:model.live="sponsorUserID"
                                                   value="{{ $sponsor->UserID }}">

                                            <p class="text-sm font-black text-slate-900">
                                                {{ trim($sponsor->firstname.' '.$sponsor->lastname) }}
                                            </p>
                                            <p class="text-xs text-slate-500">{{ $sponsor->role?->rolename ?? 'RoleID '.$sponsor->RoleID }}</p>
                                            <p class="mt-1 font-mono text-[11px] font-bold text-[var(--color-primary)]">
                                                {{ $sponsor->referralCode ?: 'no referral code' }}
                                            </p>
                                        </label>
                                    @empty
                                        <p class="text-sm text-slate-500">
                                            No RoleID 5 / 6 / 7 operations manager is available to sponsor a satellite.
                                        </p>
                                    @endforelse
                                </div>

                                @error('sponsorUserID')
                                    <p class="text-xs font-semibold text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="flex justify-end border-t border-slate-100 pt-4">
                                <button type="button" wire:click="nextStep"
                                        class="rounded-xl bg-[var(--color-primary)] px-5 py-2 text-xs font-bold text-white hover:bg-[var(--color-primary-mid)]">
                                    Continue to information
                                </button>
                            </div>
                        </div>
                    @endif

                    {{-- ========== STEP 2: INFORMATION ========== --}}
                    @if ($step === 2)
                        <div class="space-y-7">

                            <div class="space-y-4">
                                {!! $head('Applicant Personal Information', "Please provide the satellite member's personal details.") !!}

                                <div class="grid grid-cols-1 gap-4 pt-1 sm:grid-cols-2 lg:grid-cols-3">
                                    <div>
                                        <label class="{{ $lbl }}">First name *</label>
                                        <input type="text" wire:model="firstname" placeholder="Juan" class="{{ $in }}">
                                        @error('firstname') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div>
                                        <label class="{{ $lbl }}">Middle name</label>
                                        <input type="text" wire:model="middlename" placeholder="Santos" class="{{ $in }}">
                                        @error('middlename') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div>
                                        <label class="{{ $lbl }}">Last name *</label>
                                        <input type="text" wire:model="lastname" placeholder="Dela Cruz" class="{{ $in }}">
                                        @error('lastname') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div>
                                        @include('livewire.partials.ymd-picker', ['model' => 'birthdate', 'label' => 'Birthdate', 'title' => 'Select Birthdate'])
                                        @error('birthdate') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div>
                                        <label class="{{ $lbl }}">Gender</label>
                                        <select wire:model="gender" class="{{ $in }}">
                                            <option value="">Select Gender</option>
                                            <option value="Male">Male</option>
                                            <option value="Female">Female</option>
                                        </select>
                                    </div>

                                    <div>
                                        <label class="{{ $lbl }}">Civil Status</label>
                                        <select wire:model="civilstatus" class="{{ $in }}">
                                            <option value="">Select Civil Status</option>
                                            <option value="Single">Single</option>
                                            <option value="Married">Married</option>
                                            <option value="Widowed">Widowed</option>
                                            <option value="Separated">Separated</option>
                                        </select>
                                    </div>

                                    <div>
                                        <label class="{{ $lbl }}">Employment type *</label>
                                        <select wire:model="employment_type_id" class="{{ $in }}">
                                            <option value="">Select Employment Type</option>
                                            @foreach ($employmentTypes as $et)
                                                <option value="{{ $et->employment_type_id }}">{{ $et->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('employment_type_id') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div>
                                        <label class="{{ $lbl }}">Member type *</label>
                                        <select wire:model="member_type_id" class="{{ $in }}">
                                            @foreach ($memberTypes as $mt)
                                                <option value="{{ $mt->member_type_id }}">{{ $mt->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('member_type_id') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div>
                                        <label class="{{ $lbl }}">Contact number</label>
                                        <input type="text" wire:model="contactno" placeholder="09xx xxx xxxx" class="{{ $in }}">
                                        @error('contactno') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div class="sm:col-span-2">
                                        <label class="{{ $lbl }}">Address</label>
                                        <input type="text" wire:model="address" placeholder="Street, barangay, city" class="{{ $in }}">
                                        @error('address') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="flex justify-between border-t border-slate-100 pt-4">
                                <button type="button" wire:click="previousStep"
                                        class="rounded-xl border border-slate-300 px-5 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50">
                                    Back
                                </button>

                                <button type="button" wire:click="nextStep"
                                        class="rounded-xl bg-[var(--color-primary)] px-5 py-2 text-xs font-bold text-white hover:bg-[var(--color-primary-mid)]">
                                    Continue to beneficiaries
                                </button>
                            </div>
                        </div>
                    @endif

                    {{-- ========== STEP 3: BENEFICIARIES ========== --}}
                    @if ($step === 3)
                        <div class="space-y-7">

                            <div class="space-y-4">
                                {!! $head('Beneficiaries', 'Up to three. At least one is required; full name and birthdate are mandatory.') !!}

                                @if (count($beneficiaries) < \App\Livewire\AdminPages\SatelliteMembers\SatelliteMemberApplication::MAX_BENEFICIARIES)
                                    <button type="button" wire:click="addBeneficiary"
                                            class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50">
                                        + Add beneficiary
                                    </button>
                                @endif

                                <div class="space-y-3">
                                    @foreach ($beneficiaries as $index => $beneficiary)
                                        <div class="grid gap-3 rounded-xl border border-slate-200 p-3 sm:grid-cols-4" wire:key="beneficiary-{{ $index }}">
                                            <div class="sm:col-span-2">
                                                <label class="{{ $lbl }}">Full name *</label>
                                                <input type="text" wire:model="beneficiaries.{{ $index }}.fullname" class="{{ $in }}">
                                                @error('beneficiaries.'.$index.'.fullname')
                                                    <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>
                                                @enderror
                                            </div>

                                            <div>
                                                <label class="{{ $lbl }}">Relationship</label>
                                                <input type="text" wire:model="beneficiaries.{{ $index }}.relationship" class="{{ $in }}">
                                            </div>

                                            <div>
                                                @include('livewire.partials.ymd-picker', ['model' => "beneficiaries.$index.birthdate", 'label' => 'Birthdate *', 'title' => 'Select Beneficiary Birthdate'])
                                                @error('beneficiaries.'.$index.'.birthdate')
                                                    <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>
                                                @enderror
                                            </div>

                                            @if (count($beneficiaries) > 1)
                                                <button type="button" wire:click="removeBeneficiary({{ $index }})"
                                                        class="justify-self-start text-xs font-bold text-rose-600 sm:col-span-4">
                                                    Remove
                                                </button>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <div class="flex justify-between border-t border-slate-100 pt-4">
                                <button type="button" wire:click="previousStep"
                                        class="rounded-xl border border-slate-300 px-5 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50">
                                    Back
                                </button>

                                <button type="button" wire:click="nextStep"
                                        class="rounded-xl bg-[var(--color-primary)] px-5 py-2 text-xs font-bold text-white hover:bg-[var(--color-primary-mid)]">
                                    Continue to account
                                </button>
                            </div>
                        </div>
                    @endif

                    {{-- ========== STEP 4: ACCOUNT + MONEY ========== --}}
                    @if ($step === 4)
                        <form wire:submit.prevent="submit" class="space-y-7">

                            <div class="space-y-4">
                                {!! $head('Account & Security', 'The login this satellite member will use.') !!}

                                <div class="grid grid-cols-1 gap-4 pt-1 sm:grid-cols-3">
                                    <div>
                                        <label class="{{ $lbl }}">Username *</label>
                                        <input type="text" wire:model="username" class="{{ $in }}">
                                        @error('username') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div>
                                        <label class="{{ $lbl }}">Password *</label>
                                        <input type="text" wire:model="password" class="{{ $in }}">
                                        @error('password') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div>
                                        <label class="{{ $lbl }}">Email</label>
                                        <input type="email" wire:model="email" class="{{ $in }}">
                                        @error('email') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-4">
                                {!! $head('Package & Money', 'What the activation books once it is approved.') !!}

                                <div class="grid gap-4 pt-1 lg:grid-cols-2">

                                    <div class="rounded-xl border border-slate-200 p-4">
                                        <p class="text-xs font-black uppercase tracking-wide text-slate-500">Membership fee breakdown</p>

                                        <table class="mt-2 w-full text-sm">
                                            <tbody>
                                                @foreach ($fees as $fee)
                                                    <tr class="border-b border-slate-100 last:border-0">
                                                        <td class="py-1.5 text-slate-600">{{ $fee->FeeName }}</td>
                                                        <td class="py-1.5 text-right font-semibold text-slate-800">
                                                            ₱{{ number_format((float) $fee->Cost, 2) }}
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                            <tfoot>
                                                <tr>
                                                    <td class="pt-2 text-xs font-black uppercase text-slate-500">Total (MF)</td>
                                                    <td class="pt-2 text-right font-black text-slate-900">
                                                        ₱{{ number_format($quote['membership_total'], 2) }}
                                                    </td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>

                                    <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4">
                                        <p class="text-xs font-black uppercase tracking-wide text-slate-500">Package</p>

                                        <dl class="mt-2 space-y-2 text-sm">
                                            <div class="flex justify-between">
                                                <dt class="text-slate-600">Satellite type</dt>
                                                <dd class="font-bold text-slate-900">{{ $quote['type']?->type_name ?? '—' }}</dd>
                                            </div>
                                            <div class="flex justify-between">
                                                <dt class="text-slate-600">Activation amount</dt>
                                                <dd class="font-bold text-slate-900">₱{{ number_format($quote['amount'], 2) }}</dd>
                                            </div>
                                            <div class="flex justify-between">
                                                <dt class="text-slate-600">Free members</dt>
                                                <dd class="font-bold text-slate-900">{{ $quote['free_members'] }}</dd>
                                            </div>
                                            <div class="flex justify-between">
                                                <dt class="text-slate-600">Membership fees covered</dt>
                                                <dd class="font-bold text-slate-900">₱{{ number_format($quote['covered'], 2) }}</dd>
                                            </div>
                                            <div class="flex justify-between border-t border-slate-200 pt-2">
                                                <dt class="text-slate-600">Satellite fee (SF)</dt>
                                                <dd class="font-black text-[var(--color-primary)]">₱{{ number_format($quote['satellite_fee'], 2) }}</dd>
                                            </div>
                                        </dl>

                                        <p class="mt-3 rounded-lg bg-white p-3 text-[11px] leading-relaxed text-slate-500">
                                            SF = {{ number_format($quote['amount'], 2) }} −
                                            ({{ $quote['free_members'] + 1 }} × {{ number_format($quote['membership_total'], 2) }}).
                                            The free members are created with an approved activation and Completed MF ledgers,
                                            but their accounts stay Inactive until they are used.
                                        </p>

                                        <ul class="mt-2 space-y-1 text-[11px] leading-relaxed text-slate-500">
                                            <li><span class="font-bold text-slate-700">SDC</span> ₱50 per free member · Satellite Direct Commission</li>
                                            <li><span class="font-bold text-slate-700">SPF</span> ₱50 per free member · Satellite Provident Fund</li>
                                            <li><span class="font-bold text-slate-700">DR / PF</span> ₱360 + ₱50 to the sponsor</li>
                                            <li><span class="font-bold text-slate-700">OV</span> ₱50 per free member down the upline, taxed per level</li>
                                            <li><span class="font-bold text-slate-700">SOC</span> ₱50 flat, unlimited levels, when a free member invites</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>

                            <div class="flex justify-between border-t border-slate-100 pt-4">
                                <button type="button" wire:click="previousStep"
                                        class="rounded-xl border border-slate-300 px-5 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50">
                                    Back
                                </button>

                                <button type="button"
                                        @click="SwalFlow.confirm({
                                            title: 'Create satellite member?',
                                            text: 'Save this satellite membership application now?',
                                            icon: 'question',
                                            confirmText: 'Yes, create',
                                            cancelText: 'Cancel',
                                            loadingTitle: 'Creating satellite member...',
                                            loadingText: 'Saving the application.',
                                        }, () => $wire.submit())"
                                        class="rounded-xl bg-[var(--color-primary)] px-5 py-2 text-xs font-bold text-white hover:bg-[var(--color-primary-mid)]">
                                    Create satellite member
                                </button>
                            </div>
                        </form>
                    @endif

                </div>
            </div>
        </div>
        @endteleport
    @endif

    {{-- ============================================================
         APPROVAL REVIEW MODAL
    ============================================================= --}}
    @if ($showReviewModal && $review)
        @teleport('body')
        <div wire:click.self="closeReview"
             class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/70 p-3 backdrop-blur-sm sm:p-4">

            <div class="my-auto flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-2xl">

                <div class="shrink-0 border-b border-slate-200 bg-white px-5 py-4 shadow-sm">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-extrabold text-[var(--color-primary)]">Review satellite activation</h2>
                            <p class="text-xs text-slate-500">Check the package and the money before approving.</p>
                        </div>

                        <button type="button" wire:click="closeReview" title="Close"
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100 font-bold text-slate-500 transition hover:bg-rose-100 hover:text-rose-600">
                            &#10005;
                        </button>
                    </div>
                </div>

                <div class="flex-1 space-y-4 overflow-y-auto p-5">

                    {{-- Who --}}
                    <div class="grid gap-3 rounded-xl border border-slate-200 bg-slate-50/60 p-4 sm:grid-cols-2">
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Satellite member</p>
                            <p class="mt-1 text-sm font-bold text-slate-900">
                                {{ trim($review['member']->firstname.' '.$review['member']->middlename.' '.$review['member']->lastname) }}
                            </p>
                            <p class="text-xs text-slate-500">{{ $review['member']->username }}</p>
                        </div>
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Package</p>
                            <p class="mt-1 text-sm font-bold text-slate-900">{{ $review['type']?->type_name ?? '—' }}</p>
                            <p class="text-xs text-slate-500">
                                {{ $review['satellite']?->satellite_name ?? '—' }}
                                &middot; Satellite ID #{{ $review['satellite']?->satelliteID ?? '—' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Sponsor</p>
                            <p class="mt-1 text-sm font-bold text-slate-900">
                                {{ $review['sponsor'] ? trim($review['sponsor']->firstname.' '.$review['sponsor']->lastname) : '—' }}
                            </p>
                            <p class="text-xs text-slate-500">{{ $review['member']->uplineCode ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Activation</p>
                            <p class="mt-1 text-sm font-bold text-emerald-700">
                                ₱{{ number_format($review['amount'], 2) }} &middot; Pending
                            </p>
                            <p class="text-xs text-slate-500">
                                {{ $review['existing_free_members'] }} free members already exist
                            </p>
                        </div>
                    </div>

                    {{-- Money --}}
                    <div class="overflow-hidden rounded-xl border border-slate-200">
                        <div class="flex items-center justify-between bg-[var(--color-primary)] px-4 py-2.5">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-white">What approving books</h3>
                            <span class="text-[10px] font-bold text-slate-200">₱{{ number_format($review['amount'], 2) }}</span>
                        </div>

                        <dl class="divide-y divide-slate-100 text-sm">
                            <div class="flex items-center justify-between px-4 py-2">
                                <dt class="text-slate-600">Membership fee breakdown (MF)</dt>
                                <dd class="font-bold text-slate-900">₱{{ number_format($review['membership_total'], 2) }}</dd>
                            </div>
                            <div class="flex items-center justify-between px-4 py-2">
                                <dt class="text-slate-600">Free members created ({{ $review['free_members'] + 1 }} × MF covered)</dt>
                                <dd class="font-bold text-slate-900">{{ $review['free_members'] }} members</dd>
                            </div>
                            <div class="flex items-center justify-between px-4 py-2">
                                <dt class="text-slate-600">Covered by the package</dt>
                                <dd class="font-bold text-slate-900">₱{{ number_format($review['covered'], 2) }}</dd>
                            </div>
                            <div class="flex items-center justify-between bg-emerald-50 px-4 py-2">
                                <dt class="font-bold text-emerald-800">Satellite fee (SF)</dt>
                                <dd class="font-bold text-emerald-800">₱{{ number_format($review['satellite_fee'], 2) }}</dd>
                            </div>
                            <div class="flex items-center justify-between px-4 py-2">
                                <dt class="text-slate-600">SDC / SPF (₱50 each per free member)</dt>
                                <dd class="font-bold text-slate-900">₱{{ number_format($review['sdc'], 2) }} / ₱{{ number_format($review['spf'], 2) }}</dd>
                            </div>
                            <div class="flex items-center justify-between px-4 py-2">
                                <dt class="text-slate-600">Sponsor DR / PF</dt>
                                <dd class="font-bold text-slate-900">₱{{ number_format($review['dr'], 2) }} / ₱{{ number_format($review['pf'], 2) }}</dd>
                            </div>
                            @foreach ($review['ov'] as $level)
                                <div class="flex items-center justify-between px-4 py-2">
                                    <dt class="text-slate-600">OV level {{ $level['level'] }} · {{ $level['name'] }} (₱{{ number_format($level['per_member'], 2) }} × {{ $review['free_members'] }})</dt>
                                    <dd class="font-bold text-slate-900">₱{{ number_format($level['total'], 2) }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>

                    <p class="rounded-lg bg-amber-50 p-3 text-[11px] leading-relaxed text-amber-800">
                        Approving marks the activation Approved, creates the
                        {{ $review['free_members'] }} free members with approved activations and Completed MF ledgers
                        (accounts left Inactive), and books SF, SDC / SPF, sponsor DR / PF and the upline OV.
                    </p>
                </div>

                <div class="flex shrink-0 items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-5 py-3">
                    <button type="button" wire:click="closeReview"
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-100">
                        Cancel
                    </button>

                    <button type="button"
                            @click="SwalFlow.confirm({
                                title: 'Approve this satellite?',
                                html: 'This books <b>₱{{ number_format($review['amount'], 2) }}</b> and creates <b>{{ $review['free_members'] }} free members</b> for {{ $review['member']->username }}.<br><br>Type <strong>APPROVE</strong> to confirm.',
                                icon: 'warning',
                                requireConfirmWord: 'APPROVE',
                                inputPlaceholder: 'APPROVE',
                                confirmText: 'Yes, approve',
                                cancelText: 'Cancel',
                                loadingTitle: 'Approving satellite...',
                                loadingText: 'Updating records.',
                            }, () => $wire.approve({{ $reviewUserID }}))"
                            wire:loading.attr="disabled"
                            class="rounded-xl bg-emerald-600 px-5 py-2 text-xs font-bold text-white hover:bg-emerald-700">
                        Confirm &amp; approve
                    </button>
                </div>
            </div>
        </div>
        @endteleport
    @endif

    {{-- ============================================================
         FREE MEMBERS MODAL
    ============================================================= --}}
    @if ($showFreeMembersModal)
        @teleport('body')
        <div wire:click.self="closeFreeMembers"
             class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/70 p-3 backdrop-blur-sm sm:p-4">

            <div class="my-auto flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-2xl">

                <div class="shrink-0 border-b border-slate-200 bg-white px-5 py-4 shadow-sm">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-extrabold text-[var(--color-primary)]">Free members</h2>
                            <p class="text-xs text-slate-500">{{ $freeMembersPackage }}</p>
                        </div>

                        <button type="button" wire:click="closeFreeMembers" title="Close"
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100 font-bold text-slate-500 transition hover:bg-rose-100 hover:text-rose-600">
                            &#10005;
                        </button>
                    </div>
                </div>

                <div class="flex-1 overflow-auto">
                    <table class="w-full text-sm">
                        <thead class="sticky top-0 bg-slate-100 text-left text-[11px] font-black uppercase tracking-wide text-slate-600">
                            <tr>
                                <th class="px-4 py-2.5">#</th>
                                <th class="px-4 py-2.5">Member</th>
                                <th class="px-4 py-2.5">Referral</th>
                                <th class="px-4 py-2.5">Status</th>
                                <th class="px-4 py-2.5">Activation</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($freeMemberRows as $i => $row)
                                <tr class="border-t border-slate-100">
                                    <td class="px-4 py-2.5 text-xs text-slate-500">{{ $i + 1 }}</td>
                                    <td class="px-4 py-2.5">
                                        <p class="font-semibold text-slate-800">{{ $row['name'] }}</p>
                                        <p class="text-xs text-slate-500">{{ $row['username'] }}</p>
                                    </td>
                                    <td class="px-4 py-2.5 font-mono text-xs text-slate-600">{{ $row['referral'] ?: '—' }}</td>
                                    <td class="px-4 py-2.5">
                                        <span @class([
                                            'rounded-full px-2.5 py-1 text-[11px] font-bold',
                                            'bg-emerald-100 text-emerald-700' => strtolower((string) $row['status']) === 'active',
                                            'bg-amber-100 text-amber-700' => strtolower((string) $row['status']) !== 'active',
                                        ])>{{ $row['status'] }}</span>
                                    </td>
                                    <td class="px-4 py-2.5 text-xs text-slate-600">{{ $row['activation'] ?: '—' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-10 text-center text-sm text-slate-500">
                                        No free members yet. They are created when this satellite is approved.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="flex shrink-0 items-center justify-between border-t border-slate-200 bg-slate-50 px-5 py-3">
                    <p class="text-xs text-slate-500">{{ count($freeMemberRows) }} free member(s)</p>
                    <button type="button" wire:click="closeFreeMembers"
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-100">
                        Close
                    </button>
                </div>
            </div>
        </div>
        @endteleport
    @endif

</div>
