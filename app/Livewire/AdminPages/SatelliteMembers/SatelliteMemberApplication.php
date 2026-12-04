<?php

namespace App\Livewire\AdminPages\SatelliteMembers;

use App\Models\Activation;
use App\Models\Satellite;
use App\Models\SatelliteType;
use App\Models\EmploymentType;
use App\Models\MemberType;
use App\Models\User;
use App\Services\SatelliteMemberService;
use App\Support\Modules;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Satellite Members (RoleID 12) application desk.
 *
 * A four-step modal wizard that files a satellite membership straight into the
 * users table — no member row needed first:
 *
 *   1. package (satellite_types) + sponsor (a RoleID 5 / 6 / 7 manager)
 *   2. personal information
 *   3. beneficiaries
 *   4. account (login) + the money, then submit
 *
 * Submitting only creates the RoleID 12 user (users.SatelliteID = the
 * satellite type). The table's Activate button then books the Pending
 * activation for the package price, and approving it runs
 * SatelliteMemberService::approve(): MF / SF / DR / TX / PF / OV ledgers plus
 * the package's free members, already approved and paid.
 */
class SatelliteMemberApplication extends Component
{
    public int $step = 1;

    public bool $showApplicationModal = false;

    /* Approval review modal */
    public bool $showReviewModal = false;

    public ?int $reviewUserID = null;

    public ?array $review = null;

    /* Free members modal */
    public bool $showFreeMembersModal = false;

    public ?int $freeMembersUserID = null;

    public string $freeMembersPackage = '';

    public array $freeMemberRows = [];

    /* Step 1 — package + sponsor */
    public ?int $satelliteTypeID = null;

    public ?int $sponsorUserID = null;

    /* Step 2 — personal information */
    public string $firstname = '';

    public string $middlename = '';

    public string $lastname = '';

    public string $contactno = '';

    public string $address = '';

    public string $birthdate = '';

    public string $gender = '';

    public string $civilstatus = '';

    public ?int $employment_type_id = null;

    public ?int $member_type_id = 1;

    /* Step 3 — beneficiaries */
    public const MAX_BENEFICIARIES = 3;

    public array $beneficiaries = [
        ['fullname' => '', 'relationship' => '', 'birthdate' => ''],
    ];

    /* Step 4 — account */
    public string $username = '';

    public string $password = '';

    public string $email = '';

    public function mount(): void
    {
        abort_unless(
            Auth::check() && Modules::can(Modules::SATELLITE_MEMBERS, 'read'),
            403
        );
    }

    /*
    |--------------------------------------------------------------------------
    | WIZARD
    |--------------------------------------------------------------------------
    */

    public function openApplication(): void
    {
        if (! Modules::can(Modules::SATELLITE_MEMBERS, 'create')) {
            $this->dispatch('swal:error', [
                'title' => 'Not Allowed',
                'text' => 'You do not have permission to create satellite members.',
            ]);

            return;
        }

        $this->resetValidation();
        $this->showApplicationModal = true;
    }

    public function closeApplication(): void
    {
        $this->showApplicationModal = false;
        $this->resetValidation();
    }

    public function nextStep(): void
    {
        $this->validateStep($this->step);

        $this->step = min(4, $this->step + 1);
    }

    public function previousStep(): void
    {
        $this->step = max(1, $this->step - 1);
    }

    public function goToStep(int $step): void
    {
        if ($step < $this->step) {
            $this->step = max(1, $step);
        }
    }

    private function validateStep(int $step): void
    {
        match ($step) {
            1 => $this->validate([
                'satelliteTypeID' => ['required', 'integer', Rule::exists('satellite_types', 'SatelliteTypeID')->where('status', 'Active')],
                'sponsorUserID' => ['required', 'integer', Rule::exists('users', 'UserID')->whereIn('RoleID', SatelliteMemberService::SPONSOR_ROLE_IDS)],
            ], [
                'satelliteTypeID.required' => 'Choose the satellite package.',
                'sponsorUserID.required' => 'Choose the sponsor this satellite belongs to.',
            ]),
            2 => $this->validate([
                'firstname' => ['required', 'string', 'max:100'],
                'lastname' => ['required', 'string', 'max:100'],
                'middlename' => ['nullable', 'string', 'max:100'],
                'contactno' => ['nullable', 'string', 'max:20'],
                'address' => ['nullable', 'string'],
                'birthdate' => ['nullable', 'date'],
                'gender' => ['nullable', 'string', 'max:20'],
                'civilstatus' => ['nullable', 'string', 'max:20'],
                'employment_type_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('employment_types', 'employment_type_id')],
                'member_type_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('member_types', 'member_type_id')],
            ], [
                'employment_type_id.required' => 'Choose the employment type.',
                'member_type_id.required' => 'Choose the member type.',
            ]),
            3 => $this->validate([
                'beneficiaries' => ['array', 'min:1', 'max:'.self::MAX_BENEFICIARIES],
                'beneficiaries.*.fullname' => ['required', 'string', 'max:150'],
                'beneficiaries.*.relationship' => ['nullable', 'string', 'max:50'],
                'beneficiaries.*.birthdate' => ['required', 'date'],
            ]),
            4 => $this->validate([
                'username' => ['required', 'string', 'max:50', 'unique:users,username'],
                'password' => ['required', 'string', 'min:8'],
                'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            ]),
            default => null,
        };
    }

    /*
    |--------------------------------------------------------------------------
    | BENEFICIARIES
    |--------------------------------------------------------------------------
    */

    public function addBeneficiary(): void
    {
        if (count($this->beneficiaries) >= self::MAX_BENEFICIARIES) {
            return;
        }

        $this->beneficiaries[] = ['fullname' => '', 'relationship' => '', 'birthdate' => ''];
    }

    public function removeBeneficiary(int $index): void
    {
        unset($this->beneficiaries[$index]);

        $this->beneficiaries = array_values($this->beneficiaries);

        if ($this->beneficiaries === []) {
            $this->beneficiaries = [['fullname' => '', 'relationship' => '', 'birthdate' => '']];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SUBMIT
    |--------------------------------------------------------------------------
    */

    public function submit(SatelliteMemberService $service): void
    {
        if (! Modules::can(Modules::SATELLITE_MEMBERS, 'create')) {
            $this->dispatch('swal:error', [
                'title' => 'Not Allowed',
                'text' => 'You do not have permission to create satellite members.',
            ]);

            return;
        }

        $this->validateStep(1);
        $this->validateStep(2);
        $this->validateStep(4);

        $filled = array_filter(
            $this->beneficiaries,
            fn ($row) => filled($row['fullname'] ?? null)
        );

        if ($filled === []) {
            $this->addError('beneficiaries.0.fullname', 'Add at least one beneficiary.');

            return;
        }

        // beneficiaries.birthdate is NOT NULL, so it is required per row.
        foreach (array_keys($filled) as $index) {
            if (blank($this->beneficiaries[$index]['birthdate'] ?? null)) {
                $this->addError(
                    "beneficiaries.{$index}.birthdate",
                    'Beneficiary birthdate is required.'
                );

                return;
            }
        }

        $beneficiaries = array_values($filled);

        try {
            $member = $service->createApplication([
                'satellite_type_id' => $this->satelliteTypeID,
                'sponsor_user_id' => $this->sponsorUserID,
                'firstname' => $this->firstname,
                'middlename' => $this->middlename,
                'lastname' => $this->lastname,
                'username' => $this->username,
                'password' => $this->password,
                'email' => $this->email,
                'contactno' => $this->contactno,
                'address' => $this->address,
                'birthdate' => $this->birthdate ?: null,
                'gender' => $this->gender,
                'civilstatus' => $this->civilstatus,
                'employment_type_id' => $this->employment_type_id,
                'member_type_id' => $this->member_type_id ?: 1,
                'beneficiaries' => $beneficiaries,
            ]);

            Log::info('Satellite application submitted from Satellite Members page.', [
                'UserID' => $member->UserID,
                'submitted_by' => Auth::id(),
            ]);

            $this->dispatch('swal:success', [
                'title' => 'Satellite member created',
                'text' => "{$this->firstname} {$this->lastname} is in the list. Use Activate in the table to book the package activation.",
            ]);

            $this->resetApplication();
        } catch (\Throwable $e) {
            Log::error('Satellite application failed.', [
                'error' => $e->getMessage(),
                'line' => $e->getLine(),
            ]);

            $this->dispatch('swal:error', [
                'title' => 'Application failed',
                'text' => 'Something went wrong while saving the satellite application.',
            ]);
        }
    }

    private function resetApplication(): void
    {
        $this->showApplicationModal = false;
        $this->step = 1;
        $this->satelliteTypeID = null;
        $this->sponsorUserID = null;
        $this->reset([
            'firstname', 'middlename', 'lastname', 'username', 'password',
            'email', 'contactno', 'address', 'birthdate', 'gender', 'civilstatus',
            'employment_type_id', 'member_type_id',
        ]);
        $this->member_type_id = 1;
        $this->beneficiaries = [['fullname' => '', 'relationship' => '', 'birthdate' => '']];
        $this->resetValidation();
    }

    /*
    |--------------------------------------------------------------------------
    | APPROVAL
    |--------------------------------------------------------------------------
    */

    /**
     * Opens the review modal for the member's Pending activation.
     */
    public function openReview(int $userID, SatelliteMemberService $service): void
    {
        $review = $service->reviewFor($userID);

        if (! $review || ! $review['activation']) {
            $this->dispatch('swal:error', [
                'title' => 'Nothing to review',
                'text' => 'This satellite member has no activation waiting for approval.',
            ]);

            return;
        }

        $this->reviewUserID = $userID;
        $this->review = $review;
        $this->showReviewModal = true;
    }

    public function closeReview(): void
    {
        $this->showReviewModal = false;
        $this->review = null;
        $this->reviewUserID = null;
    }

    /**
     * Opens the modal listing the free members a satellite owns.
     */
    public function openFreeMembers(int $userID): void
    {
        $satellite = Satellite::where('UserID', $userID)->first();

        if (! $satellite) {
            $this->dispatch('swal:error', [
                'title' => 'No satellite record',
                'text' => 'This account has no satellite row yet.',
            ]);

            return;
        }

        $type = SatelliteType::find((int) $satellite->satellite_typeID);

        $this->freeMemberRows = User::query()
            ->where('SatelliteID', $satellite->satelliteID)
            ->where('isFree', true)
            ->with(['activations' => fn ($q) => $q->latest('ActivationID')])
            ->orderBy('UserID')
            ->get()
            ->map(fn (User $u) => [
                'userId' => $u->UserID,
                'name' => trim($u->firstname.' '.$u->lastname),
                'username' => $u->username,
                'status' => $u->status,
                'activation' => $u->activations->first()?->status,
                'referral' => $u->referralCode,
            ])
            ->all();

        $this->freeMembersUserID = $userID;
        $this->freeMembersPackage = ($type?->type_name ?? 'Satellite').' · '.$satellite->satellite_name;
        $this->showFreeMembersModal = true;
    }

    public function closeFreeMembers(): void
    {
        $this->showFreeMembersModal = false;
        $this->freeMembersUserID = null;
        $this->freeMemberRows = [];
        $this->freeMembersPackage = '';
    }

    public function activate(int $userID, SatelliteMemberService $service): void
    {
        if (! Modules::can(Modules::SATELLITE_MEMBERS, 'update')) {
            $this->dispatch('swal:error', [
                'title' => 'Not Allowed',
                'text' => 'You do not have permission to activate satellite members.',
            ]);

            return;
        }

        $activation = $service->activate($userID);

        if (! $activation) {
            $this->dispatch('swal:error', [
                'title' => 'Cannot activate',
                'text' => 'This satellite member has no open package to activate.',
            ]);

            return;
        }

        $this->dispatch('swal:success', [
            'title' => 'Activation booked',
            'text' => 'A Pending activation for ₱'.number_format((float) $activation->amount, 2).' is waiting for approval.',
        ]);
    }

    public function approve(int $userID, SatelliteMemberService $service): void
    {
        if (! Modules::can(Modules::SATELLITE_MEMBERS, 'update')) {
            $this->dispatch('swal:error', [
                'title' => 'Not Allowed',
                'text' => 'You do not have permission to approve satellite activations.',
            ]);

            return;
        }

        $activationID = Activation::query()
            ->where('UserID', $userID)
            ->where('status', 'Pending')
            ->latest('ActivationID')
            ->value('ActivationID');

        if (! $activationID) {
            $this->dispatch('swal:error', [
                'title' => 'No pending activation',
                'text' => 'This satellite member has no activation waiting for approval.',
            ]);

            return;
        }

        if (! $service->approve((int) $activationID)) {
            $this->dispatch('swal:error', [
                'title' => 'Approval failed',
                'text' => 'The satellite activation could not be approved. Check the logs.',
            ]);

            return;
        }

        $this->showReviewModal = false;
        $this->review = null;
        $this->reviewUserID = null;

        $this->dispatch('swal:success', [
            'title' => 'Satellite approved',
            'text' => 'The membership fee breakdown, satellite fee, SDC / SPF and upline commissions were booked, and the free members were created approved.',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | RENDER
    |--------------------------------------------------------------------------
    */

    public function render(SatelliteMemberService $service)
    {
        $quote = $service->quote($this->satelliteTypeID);

        $members = User::query()
            ->where('RoleID', SatelliteMemberService::ROLE_SATELLITE_MEMBER)
            ->with(['satellite', 'activations' => fn ($q) => $q->latest('ActivationID')])
            ->latest('UserID')
            ->get();

        return view('livewire.admin-pages.satellite-members.satellite-member-application', [
            'types' => $service->satelliteTypes(),
            'sponsors' => $service->sponsors(),
            'fees' => $service->membershipFees(),
            'employmentTypes' => \App\Models\EmploymentType::orderBy('name')->get(),
            'memberTypes' => \App\Models\MemberType::orderBy('name')->get(),
            'quote' => $quote,
            'members' => $members,
        ]);
    }
}
