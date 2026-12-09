<div>

    @php
        $in = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[var(--color-primary)]';
        $lbl = 'mb-1 block text-xs font-bold text-slate-700';
        $steps = [1 => 'Information', 2 => 'Beneficiaries', 3 => 'Account'];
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

        <style>
            /* Same filled primary header as the Member Registry table. */
            #satellite-members-table thead tr {
                background: var(--color-primary) !important;
            }

            #satellite-members-table thead th {
                color: #ffffff !important;
                border-bottom-color: rgba(255, 255, 255, .22) !important;
            }
        </style>

        <div class="overflow-x-auto">
            <table id="satellite-members-table" class="satellite-members-table w-full text-sm">
                <thead>
                    <tr>
                        <th class="whitespace-nowrap bg-[var(--color-primary)] px-4 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-white">#</th>
                        <th class="whitespace-nowrap bg-[var(--color-primary)] px-4 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-white">Member</th>
                        <th class="whitespace-nowrap bg-[var(--color-primary)] px-4 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-white">Package</th>
                        <th class="whitespace-nowrap bg-[var(--color-primary)] px-4 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-white">Upline</th>
                        <th class="whitespace-nowrap bg-[var(--color-primary)] px-4 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-white">Status</th>
                        <th class="whitespace-nowrap bg-[var(--color-primary)] px-4 py-3.5 text-left text-xs font-semibold uppercase tracking-wider text-white">Activation</th>
                        <th class="whitespace-nowrap bg-[var(--color-primary)] px-4 py-3.5 text-center text-xs font-semibold uppercase tracking-wider text-white">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($members as $member)
                        @php $activation = $member->activations->first(); @endphp
                        <tr wire:key="satellite-row-{{ $member->UserID }}" class="border-t border-slate-100">
                            <td class="member-number px-4 py-3">{{ $loop->iteration }}</td>
                            <td class="member-name-cell px-4 py-3">
                                <div class="font-semibold text-slate-900">
                                    {{ trim($member->firstname.' '.$member->middlename.' '.$member->lastname) }}
                                    ({{ $member->referralCode }})
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                @php $type = \App\Models\SatelliteType::find($member->satellite?->satellite_typeID); @endphp
                                <span class="font-semibold text-slate-800">{{ $type?->type_name ?? '—' }}</span>
                            </td>
                            <td class="member-contact px-4 py-3 font-mono text-xs">
                                {{ $member->uplineCode ?: '—' }}
                            </td>
                            <td class="px-4 py-3">
                                <span @class([
                                    'status-badge',
                                    'status-active' => strtolower((string) $member->status) === 'active',
                                    'status-inactive' => strtolower((string) $member->status) !== 'active',
                                ])>{{ $member->status }}</span>
                            </td>
                            <td class="px-4 py-3">
                                @if ($activation)
                                    <span @class([
                                        'status-badge',
                                        'status-active' => $activation->status === 'Approved',
                                        'status-inactive' => $activation->status !== 'Approved',
                                    ])>{{ $activation->status }}</span>
                                    <p class="mt-1 text-xs text-slate-500">
                                        ₱{{ number_format((float) $activation->amount, 2) }}
                                    </p>
                                @else
                                    <span class="text-xs text-slate-400">Not activated</span>
                                @endif
                            </td>
                            <td class="member-actions-cell px-4 py-3">
                                <div class="member-actions">
                                    @if ($canRead)
                                        <x-action-btn icon="view" tone="view"
                                            wire:click="viewMember({{ $member->UserID }})"
                                            title="View satellite details" />
                                    @endif

                                    @if ($canUpdate)
                                        <x-action-btn icon="edit" tone="edit"
                                            wire:click="editMember({{ $member->UserID }})"
                                            title="Edit satellite details" />

                                        <x-action-btn icon="key" tone="key"
                                            wire:click="promptMemberPasswordReset({{ $member->UserID }})"
                                            title="Change password" />

                                        <x-action-btn icon="access" tone="access"
                                            wire:click="openBeneficiaries({{ $member->UserID }})"
                                            title="Edit beneficiaries" />

                                        @if ($isWithdrawalActive)
                                            <x-action-btn icon="withdraw" tone="withdraw"
                                                wire:click="openWithdrawalModal({{ $member->UserID }})"
                                                title="{{ $withdrawalWindow['open'] ? 'Create withdrawal request' : $withdrawalWindow['message'] }}" />
                                        @endif
                                    @endif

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
                                                wire:click="openActivationModal({{ $member->UserID }})"
                                                wire:loading.attr="disabled"
                                                class="member-action member-action-activate">
                                            Activate Membership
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
                                Fill in the account details. The package and sponsor are chosen when you activate.
                            </p>
                        </div>

                        <button type="button" wire:click="closeApplication" title="Close"
                                class="flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 font-bold text-slate-500 transition hover:bg-rose-100 hover:text-rose-600">
                            &#10005;
                        </button>
                    </div>

                    <div class="mt-4 flex items-center gap-2">
                        @foreach ($steps as $number => $label)
                            <div class="flex items-center gap-2 {{ $number < 3 ? 'flex-1' : '' }}">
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
                                @if ($number < 3)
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

                    {{-- ========== STEP 1: INFORMATION ========== --}}
                    @if ($step === 1)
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
                                            <option value="Other">Other</option>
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
                                        <input type="text" wire:model.live="contactno" maxlength="11" inputmode="numeric" placeholder="09xx xxx xxxx" class="{{ $in }}">
                                        @error('contactno') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div class="sm:col-span-2">
                                        <label class="{{ $lbl }}">Address *</label>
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

                    {{-- ========== STEP 2: BENEFICIARIES ========== --}}
                    @if ($step === 2)
                        <div class="space-y-7">

                            <div class="space-y-4">
                                <div class="flex items-center justify-between rounded-xl bg-[var(--color-primary)] px-4 py-2.5 shadow-sm">
                                    <div>
                                        <h3 class="text-xs font-bold uppercase tracking-wider text-white sm:text-sm">Beneficiary Information</h3>
                                        <p class="mt-0.5 text-[10px] text-slate-200">All three slots are optional — leave a slot blank if you do not need it.</p>
                                    </div>
                                    <span class="hidden text-[10px] uppercase text-slate-200 sm:block">Up to 3 Dependents</span>
                                </div>

                                @foreach ($beneficiaries as $index => $beneficiary)
                                    <div wire:key="beneficiary-{{ $index }}"
                                        class="relative grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 pt-12 sm:grid-cols-2 sm:p-4 sm:pt-12 lg:grid-cols-3">
                                        <div class="absolute left-4 top-3 flex items-center gap-2">
                                            <span class="flex h-6 min-w-6 items-center justify-center rounded-full bg-[var(--color-primary)] px-2 text-[10px] font-bold text-white">{{ $index + 1 }}</span>
                                            <span class="text-xs font-bold text-slate-600">Beneficiary {{ $index + 1 }}</span>
                                        </div>

                                        <button type="button"
                                                @click="SwalFlow.confirm({
                                                    title: 'Clear Beneficiary {{ $index + 1 }}?',
                                                    text: 'This will clear the entered details for Beneficiary {{ $index + 1 }}.',
                                                    icon: 'warning',
                                                    confirmText: 'Clear',
                                                    cancelText: 'Cancel',
                                                }, () => $wire.clearBeneficiary({{ $index }}))"
                                                class="absolute right-3 top-3 rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-bold text-rose-600 shadow-sm transition hover:bg-rose-50">
                                            Clear
                                        </button>

                                        <div>
                                            <label class="{{ $lbl }}">Full Name</label>
                                            <input type="text" wire:model="beneficiaries.{{ $index }}.fullname"
                                                    placeholder="Full name of beneficiary" class="{{ $in }}">
                                            @error('beneficiaries.'.$index.'.fullname')
                                                <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        @include('livewire.partials.ymd-picker', ['model' => "beneficiaries.$index.birthdate", 'label' => 'Birthdate', 'title' => 'Select Beneficiary Birthdate'])

                                        <div>
                                            <label class="{{ $lbl }}">Relationship</label>
                                            <input type="text" wire:model="beneficiaries.{{ $index }}.relationship"
                                                    placeholder="Father, Mother, Spouse..." class="{{ $in }}">
                                        </div>

                                        @error('beneficiaries.'.$index.'.birthdate')
                                            <p class="text-xs font-semibold text-rose-600 sm:col-span-3">{{ $message }}</p>
                                        @enderror
                                    </div>
                                @endforeach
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

                    {{-- ========== STEP 3: ACCOUNT + MONEY ========== --}}
                    @if ($step === 3)
                        <form wire:submit.prevent="submit" class="space-y-7">

                            <div class="space-y-4">
                                {!! $head('Account & Security', 'The login this satellite member will use.') !!}

                                <div class="grid grid-cols-1 gap-4 pt-1 sm:grid-cols-3">
                                    <div>
                                        <label class="{{ $lbl }}">Username *</label>
                                        <input type="text" wire:model="username" class="{{ $in }}">
                                        @error('username') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div x-data="{ show: false }">
                                        <label class="{{ $lbl }}">Password *</label>
                                        <div class="relative">
                                            <input wire:model="password" :type="show ? 'text' : 'password'" placeholder="********" class="{{ $in }} pr-14">
                                            <button type="button" @click="show = !show" x-text="show ? 'Hide' : 'Show'"
                                                class="absolute inset-y-0 right-0 px-3 text-xs font-bold text-slate-500 hover:text-slate-700"></button>
                                        </div>
                                        @error('password') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div>
                                        <label class="{{ $lbl }}">Email</label>
                                        <input type="email" wire:model="email" class="{{ $in }}">
                                        @error('email') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4 text-xs leading-relaxed text-slate-600 sm:text-sm">
                                The satellite package, its amount and its free members are chosen in the
                                <span class="font-bold text-[var(--color-primary)]">Activate Membership</span> step
                                after this account is created.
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
         ACTIVATION MODAL (satellite members only — the normal member
         activation modal is a separate component)
    ============================================================= --}}
    @if ($showActivationModal && $activationMember)
        @php
            $activationSteps = [1 => 'Select Membership Variant', 2 => 'Payment Information', 3 => 'Member Classification', 4 => 'Confirmation'];
        @endphp
        @teleport('body')
        <div wire:click.self="closeActivationModal"
             class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/70 p-3 backdrop-blur-sm sm:p-4">

            <div class="my-auto flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-2xl">

                {{-- HEADER + STEPPER --}}
                <div class="shrink-0 border-b border-slate-200 bg-white px-5 py-4 shadow-sm">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="text-lg font-extrabold text-[var(--color-primary)] sm:text-xl">
                                    Membership Activation
                                </h2>
                                <span class="inline-flex items-center rounded-full bg-[var(--color-accent)] px-2.5 py-0.5 text-[0.65rem] font-bold uppercase tracking-wide text-white">
                                    Satellite Member
                                </span>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ trim($activationMember->firstname.' '.$activationMember->lastname) }}
                                &middot; {{ $activationQuote['type']?->type_name ?? 'Choose a package' }}
                            </p>
                        </div>

                        <button type="button" wire:click="closeActivationModal" title="Close"
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100 font-bold text-slate-500 transition hover:bg-rose-100 hover:text-rose-600">
                            &#10005;
                        </button>
                    </div>

                    <div class="mt-4 flex items-center gap-2">
                        @foreach ($activationSteps as $number => $label)
                            <div class="flex items-center gap-2 {{ $number < 4 ? 'flex-1' : '' }}">
                                <span @class([
                                    'flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                                    'bg-[var(--color-primary)] text-white' => $activationStep >= $number,
                                    'bg-slate-100 text-slate-500' => $activationStep < $number,
                                ])>
                                    {{ $activationStep > $number ? '✓' : $number }}
                                </span>
                                <span @class([
                                    'hidden text-xs font-bold sm:block',
                                    'text-[var(--color-primary)]' => $activationStep >= $number,
                                    'text-slate-400' => $activationStep < $number,
                                ])>{{ $label }}</span>
                                @if ($number < 4)
                                    <div @class([
                                        'h-0.5 flex-1 rounded',
                                        'bg-[var(--color-primary)]' => $activationStep > $number,
                                        'bg-slate-200' => $activationStep <= $number,
                                    ])></div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="min-h-0 flex-1 space-y-5 overflow-y-auto bg-slate-50 p-4 sm:p-6">

                    {{-- STEP 1: SELECT MEMBERSHIP VARIANT --}}
                    @if ($activationStep === 1)
                        <div class="rounded-xl bg-[var(--color-primary)] px-4 py-2.5 shadow-sm">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-white sm:text-sm">Select Membership Variant</h3>
                            <p class="mt-0.5 text-[10px] text-slate-200">Choose the satellite package this activation will book.</p>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            @foreach ($activationTypes as $type)
                                <label wire:key="activation-type-{{ $type->SatelliteTypeID }}"
                                       @class([
                                           'cursor-pointer rounded-xl border p-4 transition',
                                           'border-[var(--color-primary)] bg-[var(--color-primary-tint)] ring-2 ring-[var(--color-primary)]/20' => (int) $activationTypeID === (int) $type->SatelliteTypeID,
                                           'border-slate-200 bg-white hover:border-slate-400' => (int) $activationTypeID !== (int) $type->SatelliteTypeID,
                                       ])>
                                    <input type="radio" class="sr-only" wire:model.live="activationTypeID" value="{{ $type->SatelliteTypeID }}">
                                    <p class="text-sm font-black text-slate-900">{{ $type->type_name }}</p>
                                    <p class="mt-1 text-xl font-black text-[var(--color-primary)]">₱{{ number_format((float) $type->amount, 2) }}</p>
                                    <p class="mt-1 text-xs text-slate-500">{{ $type->free_members }} free members</p>
                                </label>
                            @endforeach
                        </div>

                        <div class="space-y-4">
                            <div class="rounded-xl bg-[var(--color-primary)] px-4 py-2.5 shadow-sm">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-white sm:text-sm">Select Where To Under</h3>
                                <p class="mt-0.5 text-[10px] text-slate-200">The RoleID 5 / 6 / 7 manager this satellite goes under. Their referral code becomes the upline code.</p>
                            </div>

                            <div class="grid gap-3 sm:grid-cols-3">
                                @forelse ($activationSponsors as $sponsor)
                                    <label wire:key="activation-sponsor-{{ $sponsor->UserID }}"
                                           @class([
                                               'cursor-pointer rounded-xl border p-4 transition',
                                               'border-[var(--color-primary)] bg-[var(--color-primary-tint)] ring-2 ring-[var(--color-primary)]/20' => (int) $activationSponsorID === (int) $sponsor->UserID,
                                               'border-slate-200 bg-white hover:border-slate-400' => (int) $activationSponsorID !== (int) $sponsor->UserID,
                                           ])>
                                        <input type="radio" class="sr-only" wire:model.live="activationSponsorID" value="{{ $sponsor->UserID }}">
                                        <p class="text-sm font-black text-slate-900">
                                            {{ trim($sponsor->firstname.' '.$sponsor->lastname) }}
                                        </p>
                                        <p class="text-xs text-slate-500">{{ $sponsor->role?->rolename ?? 'RoleID '.$sponsor->RoleID }}</p>
                                        <p class="mt-1 font-mono text-[11px] font-bold text-[var(--color-primary)]">
                                            {{ $sponsor->referralCode ?: 'no referral code' }}
                                        </p>
                                    </label>
                                @empty
                                    <p class="text-sm text-slate-500">No operations manager is available to sponsor a satellite.</p>
                                @endforelse
                            </div>
                        </div>
                    @endif

                    {{-- STEP 2: PAYMENT INFORMATION --}}
                    @if ($activationStep === 2)
                        @php
                            $payAmount = (float) ($activationQuote['amount'] ?? 0);
                            $payFee = (($paymentMethod === 'GCash' && $gcashConvenienceFeeEnabled)
                                || ($paymentMethod === 'Maya' && $paymayaConvenienceFeeEnabled))
                                ? round($payAmount * 0.01, 2)
                                : 0;
                            $payTotal = round($payAmount + $payFee, 2);
                        @endphp

                        <div class="rounded-xl bg-[var(--color-primary)] px-4 py-2.5 shadow-sm">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-white sm:text-sm">Payment Information</h3>
                            <p class="mt-0.5 text-[10px] text-slate-200">How the satellite package will be paid.</p>
                        </div>

                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            @foreach ([
                                'Cash' => ['enabled' => true, 'note' => 'Walk-in Payment'],
                                'GCash' => ['enabled' => $gcashEnabled, 'note' => 'Online Payment'],
                                'Maya' => ['enabled' => $paymayaEnabled, 'note' => 'Online Payment'],
                                'Bank Transfer' => ['enabled' => $bankEnabled, 'note' => 'Online Payment'],
                            ] as $method => $meta)
                                <label wire:key="payment-method-{{ $loop->index }}"
                                       @class([
                                           'flex items-center gap-3 rounded-xl border p-3.5 transition',
                                           'cursor-pointer' => $meta['enabled'],
                                           'cursor-not-allowed bg-slate-100 border-slate-200 opacity-60' => ! $meta['enabled'],
                                           'border-[var(--color-primary)] bg-[var(--color-primary-tint)] ring-2 ring-[var(--color-primary)]/20' => $meta['enabled'] && $paymentMethod === $method,
                                           'border-slate-300 bg-white hover:border-[var(--color-primary)]' => $meta['enabled'] && $paymentMethod !== $method,
                                       ])>
                                    <input type="radio" wire:model.live="paymentMethod" value="{{ $method }}"
                                           @disabled(! $meta['enabled']) class="h-4 w-4 shrink-0">
                                    <div>
                                        <span class="block text-sm font-bold text-slate-700">
                                            {{ $method }}
                                            @unless ($meta['enabled'])
                                                <span class="text-[10px] text-red-500">(Unavailable)</span>
                                            @endunless
                                        </span>
                                        <span class="block text-[11px] text-slate-500">
                                            {{ $meta['enabled'] ? $meta['note'] : 'Currently unavailable' }}
                                        </span>
                                    </div>
                                </label>
                            @endforeach
                        </div>

                        @if ($paymentMethod === 'Cash')
                            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4">
                                <p class="text-sm font-bold text-amber-800">Cash Payment — Walk-in</p>
                                <p class="mt-1 text-xs text-amber-700">The activation will be recorded as Walk-in (W).</p>
                            </div>
                        @else
                            <div class="space-y-3 rounded-xl border border-[var(--color-primary-tint-border)] bg-[var(--color-primary-tint)] p-4">
                                <p class="text-sm font-bold text-[var(--color-primary-dark)]">
                                    {{ $paymentMethod === 'Maya' ? 'Maya' : $paymentMethod }} Payment
                                </p>

                                @if ($paymentMethod === 'GCash')
                                    <div class="rounded-lg border border-[var(--color-primary-tint-border)] bg-white p-3 text-sm">
                                        <p><span class="font-bold text-slate-700">Send to (GCash Name):</span> {{ $gcashName ?: '—' }}</p>
                                        <p class="mt-1"><span class="font-bold text-slate-700">GCash Number:</span> {{ $gcashNumber ?: '—' }}</p>
                                    </div>
                                @elseif ($paymentMethod === 'Maya')
                                    <div class="rounded-lg border border-[var(--color-primary-tint-border)] bg-white p-3 text-sm">
                                        <p><span class="font-bold text-slate-700">Send to (Maya Name):</span> {{ $paymayaName ?: '—' }}</p>
                                        <p class="mt-1"><span class="font-bold text-slate-700">Maya Number:</span> {{ $paymayaNumber ?: '—' }}</p>
                                    </div>
                                @elseif ($paymentMethod === 'Bank Transfer')
                                    <div class="rounded-lg border border-[var(--color-primary-tint-border)] bg-white p-3 text-sm">
                                        <p><span class="font-bold text-slate-700">Bank:</span> {{ $bankName ?: '—' }}</p>
                                        <p class="mt-1"><span class="font-bold text-slate-700">Account Name:</span> {{ $bankAccountName ?: '—' }}</p>
                                        <p class="mt-1"><span class="font-bold text-slate-700">Account Number:</span> {{ $bankAccountNumber ?: '—' }}</p>
                                    </div>
                                @endif

                                <p class="text-xs text-[var(--color-primary)]">The activation will be recorded as Online (O).</p>

                                <div>
                                    <label class="{{ $lbl }}">Payment Reference *</label>
                                    <input type="text" wire:model="paymentReference" placeholder="Reference number" class="{{ $in }} bg-white">
                                </div>
                            </div>
                        @endif

                        <div class="rounded-xl border border-slate-200 bg-white p-4">
                            <div class="flex items-center justify-between py-1 text-sm">
                                <span class="text-slate-600">Membership amount</span>
                                <span class="font-semibold text-slate-800">₱{{ number_format($payAmount, 2) }}</span>
                            </div>
                            @if ($payFee > 0)
                                <div class="flex items-center justify-between border-t border-slate-100 py-1 text-sm">
                                    <span class="text-slate-600">{{ $paymentMethod }} convenience fee (1%)</span>
                                    <span class="font-semibold text-slate-800">₱{{ number_format($payFee, 2) }}</span>
                                </div>
                            @endif
                            <div class="mt-2 flex items-center justify-between rounded-xl bg-slate-50 px-4 py-3">
                                <span class="text-sm font-extrabold text-[var(--color-primary)]">Total Amount to Pay</span>
                                <span class="text-xl font-extrabold text-[var(--color-primary)]">₱{{ number_format($payTotal, 2) }}</span>
                            </div>
                        </div>
                    @endif

                    {{-- STEP 3: MEMBER CLASSIFICATION --}}
                    @if ($activationStep === 3)
                        <div class="rounded-xl bg-[var(--color-primary)] px-4 py-2.5 shadow-sm">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-white sm:text-sm">Member Classification</h3>
                            <p class="mt-0.5 text-[10px] text-slate-200">Employment and member type recorded with the activation.</p>
                        </div>

                        <div>
                            <label class="{{ $lbl }}">Employment Type</label>
                            <select wire:model="classificationEmploymentType" class="{{ $in }}">
                                <option value="">No Employment Type</option>
                                @foreach ($employmentTypes as $type)
                                    <option value="{{ $type->employment_type_id }}">{{ $type->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="{{ $lbl }}">Member Type</label>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                @forelse ($memberTypes as $type)
                                    <label wire:key="activation-member-type-{{ $type->member_type_id }}"
                                           @class([
                                               'flex cursor-pointer items-center gap-3 rounded-xl border p-3.5 transition',
                                               'border-[var(--color-primary)] bg-[var(--color-primary-tint)] ring-2 ring-[var(--color-primary)]/20' => (int) $classificationMemberType === (int) $type->member_type_id,
                                               'border-slate-300 bg-white hover:border-[var(--color-primary)]' => (int) $classificationMemberType !== (int) $type->member_type_id,
                                           ])>
                                        <input type="radio" wire:model.live="classificationMemberType" value="{{ $type->member_type_id }}" class="h-4 w-4 shrink-0">
                                        <span class="text-sm font-bold text-slate-700">{{ $type->name }}</span>
                                    </label>
                                @empty
                                    <p class="text-sm text-slate-500">No active member type is available.</p>
                                @endforelse
                            </div>
                        </div>

                        <div class="space-y-3">
                            <div class="flex items-center justify-between">
                                <label class="{{ $lbl }} mb-0">Beneficiaries</label>
                                <span class="text-[10px] font-bold uppercase text-slate-400">Up to 3, all optional</span>
                            </div>

                            @foreach ($activationBeneficiaries as $index => $beneficiary)
                                <div wire:key="activation-beneficiary-{{ $index }}"
                                    class="relative grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-3 pt-12 sm:grid-cols-2 sm:p-4 sm:pt-12 lg:grid-cols-3">
                                    <div class="absolute left-4 top-3 flex items-center gap-2">
                                        <span class="flex h-6 min-w-6 items-center justify-center rounded-full bg-[var(--color-primary)] px-2 text-[10px] font-bold text-white">{{ $index + 1 }}</span>
                                        <span class="text-xs font-bold text-slate-600">Beneficiary {{ $index + 1 }}</span>
                                    </div>

                                    <button type="button"
                                            wire:click="clearActivationBeneficiary({{ $index }})"
                                            class="absolute right-3 top-3 rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-bold text-rose-600 shadow-sm transition hover:bg-rose-50">
                                        Clear
                                    </button>

                                    <div>
                                        <label class="{{ $lbl }}">Full Name</label>
                                        <input type="text" wire:model="activationBeneficiaries.{{ $index }}.fullname"
                                                placeholder="Full name of beneficiary" class="{{ $in }}">
                                    </div>

                                    @include('livewire.partials.ymd-picker', ['model' => "activationBeneficiaries.$index.birthdate", 'label' => 'Birthdate', 'title' => 'Select Beneficiary Birthdate'])

                                    <div>
                                        <label class="{{ $lbl }}">Relationship</label>
                                        <input type="text" wire:model="activationBeneficiaries.{{ $index }}.relationship"
                                                placeholder="Father, Mother, Spouse..." class="{{ $in }}">
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    {{-- STEP 4: CONFIRMATION --}}
                    @if ($activationStep === 4)
                        <div class="rounded-xl bg-[var(--color-primary)] px-4 py-2.5 shadow-sm">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-white sm:text-sm">Confirmation</h3>
                            <p class="mt-0.5 text-[10px] text-slate-200">Verify the package and payment details before activating.</p>
                        </div>

                        <dl class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white text-sm">
                            <div class="flex items-center justify-between px-4 py-2.5">
                                <dt class="text-slate-600">Member</dt>
                                <dd class="font-bold text-slate-900">{{ trim($activationMember->firstname.' '.$activationMember->lastname) }} ({{ $activationMember->referralCode }})</dd>
                            </div>
                            <div class="flex items-center justify-between px-4 py-2.5">
                                <dt class="text-slate-600">Package</dt>
                                <dd class="font-bold text-slate-900">{{ $activationQuote['type']?->type_name ?? '—' }}</dd>
                            </div>
                            <div class="flex items-center justify-between px-4 py-2.5">
                                <dt class="text-slate-600">Activation amount</dt>
                                <dd class="font-bold text-[var(--color-primary)]">₱{{ number_format((float) ($activationQuote['amount'] ?? 0), 2) }}</dd>
                            </div>
                            <div class="flex items-center justify-between px-4 py-2.5">
                                <dt class="text-slate-600">Free members</dt>
                                <dd class="font-bold text-slate-900">{{ $activationQuote['free_members'] ?? 0 }}</dd>
                            </div>
                            <div class="flex items-center justify-between px-4 py-2.5">
                                <dt class="text-slate-600">Payment method</dt>
                                <dd class="font-bold text-slate-900">{{ $paymentMethod }}</dd>
                            </div>
                            @if ($paymentMethod !== 'Cash')
                                <div class="flex items-center justify-between px-4 py-2.5">
                                    <dt class="text-slate-600">Payment reference</dt>
                                    <dd class="font-bold text-slate-900">{{ $paymentReference ?: '—' }}</dd>
                                </div>
                            @endif
                            <div class="flex items-center justify-between px-4 py-2.5">
                                <dt class="text-slate-600">Employment type</dt>
                                <dd class="font-bold text-slate-900">
                                    {{ optional($employmentTypes->firstWhere('employment_type_id', $classificationEmploymentType))->name ?? '—' }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between px-4 py-2.5">
                                <dt class="text-slate-600">Member type</dt>
                                <dd class="font-bold text-slate-900">
                                    {{ optional($memberTypes->firstWhere('member_type_id', $classificationMemberType))->name ?? '—' }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between px-4 py-2.5">
                                <dt class="text-slate-600">Beneficiaries</dt>
                                <dd class="font-bold text-slate-900">{{ collect($activationBeneficiaries)->filter(fn ($b) => filled($b['fullname']))->count() }}</dd>
                            </div>
                        </dl>

                        <p class="rounded-xl bg-amber-50 p-3 text-[11px] leading-relaxed text-amber-800">
                            Confirming books a Pending activation for this package. It still needs to be reviewed and approved
                            before the membership fee, satellite fee and free members are released.
                        </p>
                    @endif
                </div>

                {{-- FOOTER --}}
                <div class="flex shrink-0 items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-5 py-3">
                    @if ($activationStep > 1)
                        <button type="button" wire:click="previousActivationStep"
                                class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-100">
                            &larr; Back
                        </button>
                    @else
                        <button type="button" wire:click="closeActivationModal"
                                class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-100">
                            Cancel
                        </button>
                    @endif

                    @if ($activationStep < 4)
                        <button type="button" wire:click="nextActivationStep" wire:loading.attr="disabled"
                                class="rounded-xl bg-[var(--color-primary)] px-5 py-2 text-xs font-bold text-white hover:opacity-90">
                            Next &rarr;
                        </button>
                    @else
                        <button type="button"
                                wire:loading.attr="disabled"
                                onclick="SwalFlow.confirm({
                                    title: 'Activate this satellite member?',
                                    html: 'This books a Pending activation for <b>₱{{ number_format((float) ($activationQuote['amount'] ?? 0), 2) }}</b>.<br><br>Type <strong>Activate</strong> to confirm.',
                                    icon: 'warning',
                                    requireConfirmWord: 'Activate',
                                    inputPlaceholder: 'Activate',
                                    confirmText: 'Yes, activate',
                                    cancelText: 'Cancel',
                                    loadingTitle: 'Booking activation...',
                                    loadingText: 'Please wait.',
                                }, () => Livewire.find('{{ $this->getId() }}').call('bookActivation'))"
                                class="rounded-xl bg-emerald-600 px-5 py-2 text-xs font-bold text-white hover:bg-emerald-700">
                            Confirm &amp; activate
                        </button>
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
                            <div class="flex items-center gap-2">
                                <h2 class="text-xl font-extrabold text-[var(--color-primary)]">Activation Review</h2>
                                <span class="inline-flex items-center rounded-full bg-[var(--color-accent)] px-2.5 py-0.5 text-[0.65rem] font-bold uppercase tracking-wide text-white">
                                    Satellite Member
                                </span>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">Review the member's activation request and beneficiary information.</p>
                        </div>

                        <button type="button" wire:click="closeReview" title="Close"
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100 font-bold text-slate-500 transition hover:bg-rose-100 hover:text-rose-600">
                            &#10005;
                        </button>
                    </div>
                </div>

                <div class="flex-1 space-y-4 overflow-y-auto p-5">

                    {{-- MEMBER INFORMATION --}}
                    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                        <div class="bg-[var(--color-primary)] px-4 py-2.5">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-white">Member Information</h3>
                        </div>
                        <div class="grid grid-cols-1 gap-4 p-4 sm:grid-cols-2 lg:grid-cols-3">
                            <div>
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Full Name</p>
                                <p class="mt-1 text-sm font-bold text-slate-900">{{ trim($review['member']->firstname.' '.$review['member']->middlename.' '.$review['member']->lastname) }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Username</p>
                                <p class="mt-1 text-sm font-bold text-slate-900">{{ $review['member']->username }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Referral Code</p>
                                <p class="mt-1 text-sm font-bold text-slate-900">{{ $review['member']->referralCode ?: '—' }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Contact Number</p>
                                <p class="mt-1 text-sm font-bold text-slate-900">{{ $review['member']->contactno ?: '—' }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Gender</p>
                                <p class="mt-1 text-sm font-bold text-slate-900">{{ $review['member']->gender ?: '—' }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Birthdate</p>
                                <p class="mt-1 text-sm font-bold text-slate-900">
                                    {{ $review['member']->birthdate ? \Carbon\Carbon::parse($review['member']->birthdate)->format('F d, Y') : '—' }}
                                </p>
                            </div>
                            <div class="sm:col-span-2 lg:col-span-3">
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Address</p>
                                <p class="mt-1 text-sm font-bold text-slate-900">{{ $review['member']->address ?: '—' }}</p>
                            </div>
                        </div>
                    </section>

                    {{-- ACTIVATION INFORMATION --}}
                    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                        <div class="bg-[var(--color-primary)] px-4 py-2.5">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-white">Activation Information</h3>
                        </div>
                        <div class="grid grid-cols-1 gap-4 p-4 sm:grid-cols-2 lg:grid-cols-3">
                            <div>
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Activation ID</p>
                                <p class="mt-1 text-sm font-bold text-slate-900">#{{ $review['activation']?->ActivationID }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Amount</p>
                                <p class="mt-1 text-lg font-extrabold text-[var(--color-primary)]">₱{{ number_format($review['amount'], 2) }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Payment Method</p>
                                <p class="mt-1 text-sm font-bold text-slate-900">{{ $review['activation']?->payment_method ?? 'Cash' }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Activation Type</p>
                                <p class="mt-1 text-sm font-bold text-slate-900">
                                    {{ $review['activation']?->type === 'W' ? 'Walk-in' : ($review['activation']?->type ? 'Online' : '—') }}
                                </p>
                            </div>
                            <div>
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Payment Reference</p>
                                <p class="mt-1 break-all text-sm font-bold text-slate-900">{{ $review['activation']?->payment_reference ?? 'Cash Payment' }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Request Status</p>
                                <span class="mt-2 inline-flex rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-700">
                                    {{ $review['activation']?->status ?? 'Pending' }}
                                </span>
                            </div>
                        </div>
                    </section>

                    {{-- PAYMENT BREAKDOWN --}}
                    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                        <div class="flex items-center justify-between bg-[var(--color-primary)] px-4 py-2.5">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-white">Payment Breakdown</h3>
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

                    {{-- REFERRAL INFORMATION --}}
                    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                        <div class="bg-[var(--color-primary)] px-4 py-2.5">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-white">Referral Information</h3>
                        </div>
                        <div class="grid grid-cols-1 gap-4 p-4 sm:grid-cols-2">
                            <div>
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Upline Code</p>
                                <p class="mt-1 text-sm font-bold text-slate-900">{{ $review['member']->uplineCode ?: '—' }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-500">Referral Member</p>
                                <p class="mt-1 text-sm font-bold text-slate-900">
                                    {{ $review['sponsor'] ? trim($review['sponsor']->firstname.' '.$review['sponsor']->lastname) : 'No referral member found' }}
                                </p>
                            </div>
                        </div>
                    </section>

                    {{-- BENEFICIARIES --}}
                    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                        <div class="bg-[var(--color-primary)] px-4 py-2.5">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-white">Beneficiaries</h3>
                        </div>
                        <div class="divide-y divide-slate-100">
                            @forelse ($review['member']->beneficiaries as $beneficiary)
                                <div class="flex items-center justify-between gap-4 px-4 py-2.5 text-sm">
                                    <span class="font-bold text-slate-900">{{ $beneficiary->fullname }}</span>
                                    <span class="text-xs text-slate-500">
                                        {{ $beneficiary->relationship ?: '—' }} &middot;
                                        {{ $beneficiary->birthdate ? \Carbon\Carbon::parse($beneficiary->birthdate)->format('F d, Y') : '—' }}
                                    </span>
                                </div>
                            @empty
                                <p class="px-4 py-4 text-sm text-slate-500">No beneficiaries on file.</p>
                            @endforelse
                        </div>
                    </section>

                    {{-- EXISTING REVIEW DATA --}}
                    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                        <div class="bg-[var(--color-primary)] px-4 py-2.5">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-white">Package &amp; Approval Summary</h3>
                        </div>
                        <dl class="divide-y divide-slate-100 text-sm">
                            <div class="flex items-center justify-between px-4 py-2">
                                <dt class="text-slate-600">Package</dt>
                                <dd class="font-bold text-slate-900">{{ $review['type']?->type_name ?? '—' }}</dd>
                            </div>
                            <div class="flex items-center justify-between px-4 py-2">
                                <dt class="text-slate-600">Satellite</dt>
                                <dd class="font-bold text-slate-900">{{ $review['satellite']?->satellite_name ?? '—' }} &middot; #{{ $review['satellite']?->satelliteID ?? '—' }}</dd>
                            </div>
                            <div class="flex items-center justify-between px-4 py-2">
                                <dt class="text-slate-600">Free members already exist</dt>
                                <dd class="font-bold text-slate-900">{{ $review['existing_free_members'] }}</dd>
                            </div>
                        </dl>
                        <p class="border-t border-slate-100 bg-amber-50 p-3 text-[11px] leading-relaxed text-amber-800">
                            Approving marks the activation Approved, creates the
                            {{ $review['free_members'] }} free members with approved activations and Completed MF ledgers
                            (accounts left Inactive), and books SF, SDC / SPF, sponsor DR / PF and the upline OV.
                        </p>
                    </section>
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
                                <th class="px-4 py-2.5">Account Status</th>
                                <th class="px-4 py-2.5">Activation</th>
                                <th class="px-4 py-2.5 text-right">Action</th>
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
                                    <td class="px-4 py-2.5 text-right">
                                        @if (strtolower((string) $row['status']) === 'active')
                                            <button type="button"
                                                    @click="SwalFlow.confirm({
                                                        title: 'Change account status to Inactive?',
                                                        html: 'The account status of <b>{{ $row['username'] }}</b> will be changed to <b>Inactive</b>. Their activation record is not affected.',
                                                        icon: 'warning',
                                                        confirmText: 'Yes, set Inactive',
                                                        cancelText: 'Cancel',
                                                        loadingTitle: 'Updating status...',
                                                        loadingText: 'Please wait.',
                                                    }, () => $wire.setFreeMemberStatus({{ $row['userId'] }}, 'Inactive'))"
                                                    wire:loading.attr="disabled"
                                                    class="rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-bold text-rose-700 hover:bg-rose-100">
                                                Set Inactive
                                            </button>
                                        @else
                                            <button type="button"
                                                    @click="SwalFlow.confirm({
                                                        title: 'Change account status to Active?',
                                                        html: 'The account status of <b>{{ $row['username'] }}</b> will be changed to <b>Active</b>. Their activation record is not affected.',
                                                        icon: 'question',
                                                        confirmText: 'Yes, set Active',
                                                        cancelText: 'Cancel',
                                                        loadingTitle: 'Updating status...',
                                                        loadingText: 'Please wait.',
                                                    }, () => $wire.setFreeMemberStatus({{ $row['userId'] }}, 'Active'))"
                                                    wire:loading.attr="disabled"
                                                    class="rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-bold text-white hover:opacity-90">
                                                Set Active
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">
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

@script
    <script>
        $wire.on('set-member-password', (data) => {
            const d = Array.isArray(data) ? data[0] : data;
            const id = d?.id;
            const name = d?.name || 'this member';

            if (!id) return;

            Swal.fire({
                title: 'Set New Password',
                width: 460,
                html:
                    '<div style="text-align:left">' +
                        '<p style="margin:0 0 12px;font-size:13px;color:#475569">Setting a new password for <b style="color:var(--color-primary)">' + name + '</b>.</p>' +
                        '<input id="sat-pw" type="password" autocomplete="new-password" placeholder="New password" class="swal2-input" style="margin:0 0 10px;width:100%">' +
                        '<input id="sat-pw2" type="password" autocomplete="new-password" placeholder="Confirm password" class="swal2-input" style="margin:0;width:100%">' +
                        '<p style="margin:10px 0 0;font-size:11px;color:#64748B">' + (d?.hint || '') + '</p>' +
                    '</div>',
                showCancelButton: true,
                confirmButtonText: 'Update password',
                cancelButtonText: 'Cancel',
                confirmButtonColor: 'var(--color-primary)',
                focusConfirm: false,
                preConfirm: () => {
                    const pw = document.getElementById('sat-pw').value;
                    const pw2 = document.getElementById('sat-pw2').value;

                    if (!pw) {
                        Swal.showValidationMessage('Password is required.');
                        return false;
                    }

                    if (pw !== pw2) {
                        Swal.showValidationMessage('Passwords do not match.');
                        return false;
                    }

                    return pw;
                },
            }).then((result) => {
                if (!result.isConfirmed) return;

                SwalFlow.loading('Updating password...', 'Please wait.');
                $wire.resetMemberPassword(id, result.value);
            });
        });
    </script>
@endscript

</div>
