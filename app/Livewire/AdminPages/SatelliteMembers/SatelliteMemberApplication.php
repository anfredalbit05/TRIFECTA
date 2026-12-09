<?php

namespace App\Livewire\AdminPages\SatelliteMembers;

use App\Models\Activation;
use App\Models\Beneficiary;
use App\Models\Satellite;
use App\Models\SatelliteType;
use App\Models\EmploymentType;
use App\Models\MemberType;
use App\Models\Setting;
use App\Models\User;
use App\Mail\PasswordResetConfirmation;
use App\Services\SatelliteMemberService;
use App\Services\WithdrawalWindowService;
use App\Support\Modules;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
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
        ['fullname' => '', 'relationship' => '', 'birthdate' => ''],
        ['fullname' => '', 'relationship' => '', 'birthdate' => ''],
    ];

    /* Step 4 — account */
    public string $username = '';

    public string $password = '';

    public string $email = '';

    /*
    |--------------------------------------------------------------------------
    | ACTIVATION MODAL (satellite only — the normal member activation is a
    | separate component and is not touched by any of this)
    |--------------------------------------------------------------------------
    */

    public bool $showActivationModal = false;

    public ?int $activationUserID = null;

    public ?int $activationTypeID = null;

    public ?int $activationSponsorID = null;

    public int $activationStep = 1;

    public string $paymentMethod = 'Cash';

    public string $paymentReference = '';

    public array $activationBeneficiaries = [
        ['fullname' => '', 'relationship' => '', 'birthdate' => ''],
        ['fullname' => '', 'relationship' => '', 'birthdate' => ''],
        ['fullname' => '', 'relationship' => '', 'birthdate' => ''],
    ];

    public bool $gcashEnabled = false;

    public bool $paymayaEnabled = false;

    public bool $bankEnabled = false;

    public bool $gcashConvenienceFeeEnabled = false;

    public bool $paymayaConvenienceFeeEnabled = false;

    public string $gcashName = '';

    public string $gcashNumber = '';

    public string $paymayaName = '';

    public string $paymayaNumber = '';

    public string $bankName = '';

    public string $bankAccountName = '';

    public string $bankAccountNumber = '';

    public ?int $classificationEmploymentType = null;

    public ?int $classificationMemberType = null;

    public ?User $activationMember = null;

    public ?Satellite $activationSatellite = null;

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

        $this->step = min(3, $this->step + 1);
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
                'firstname' => ['required', 'string', 'max:100'],
                'lastname' => ['required', 'string', 'max:100'],
                'middlename' => ['nullable', 'string', 'max:100'],
                'contactno' => ['nullable', 'digits:11'],
                'address' => ['required', 'string', 'max:500'],
                'birthdate' => ['nullable', 'date'],
                'gender' => ['nullable', 'string', 'max:20'],
                'civilstatus' => ['nullable', 'string', 'max:20'],
                'employment_type_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('employment_types', 'employment_type_id')],
                'member_type_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('member_types', 'member_type_id')],
            ], [
                'employment_type_id.required' => 'Choose the employment type.',
                'member_type_id.required' => 'Choose the member type.',
                'address.required' => 'The address is required.',
                'contactno.digits' => 'The contact number must be exactly 11 digits.',
            ]),
            2 => $this->validateBeneficiaries(),
            3 => $this->validate([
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

    /**
     * Beneficiaries are optional: a completely blank row is ignored, but a
     * row that was started needs the full name and birthdate the schema requires.
     */
    private function validateBeneficiaries(): array
    {
        $validated = $this->validate([
            'beneficiaries' => ['array', 'max:'.self::MAX_BENEFICIARIES],
            'beneficiaries.*.fullname' => ['nullable', 'string', 'max:150'],
            'beneficiaries.*.relationship' => ['nullable', 'string', 'max:50'],
            'beneficiaries.*.birthdate' => ['nullable', 'date'],
        ]);

        $errors = [];

        foreach ($this->beneficiaries as $index => $row) {
            $fullname = trim((string) ($row['fullname'] ?? ''));
            $birthdate = trim((string) ($row['birthdate'] ?? ''));
            $relationship = trim((string) ($row['relationship'] ?? ''));

            if ($fullname === '' && $birthdate === '' && $relationship === '') {
                continue;
            }

            if ($fullname === '') {
                $errors["beneficiaries.{$index}.fullname"] = 'Full name is required when this beneficiary is filled in.';
            }

            if ($birthdate === '') {
                $errors["beneficiaries.{$index}.birthdate"] = 'Birthdate is required when this beneficiary is filled in.';
            }
        }

        if ($errors !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }

        return $validated;
    }

    /** Clear one beneficiary slot without deleting the row. */
    public function clearBeneficiary(int $index): void
    {
        if (! isset($this->beneficiaries[$index])) {
            return;
        }

        $this->beneficiaries[$index] = ['fullname' => '', 'relationship' => '', 'birthdate' => ''];

        $this->resetValidation("beneficiaries.{$index}.fullname");
        $this->resetValidation("beneficiaries.{$index}.birthdate");
        $this->resetValidation("beneficiaries.{$index}.relationship");
    }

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
    | REAL-TIME FORMATTING
    |--------------------------------------------------------------------------
    */

    /** Contact number keeps the same 11-digit (09xxxxxxxxx) shape as the
     *  normal member application modal. */
    public function updated($property, $value): void
    {
        if ($property !== 'contactno') {
            return;
        }

        $v = (string) $value;

        if (trim($v) === '') {
            $this->contactno = '';

            return;
        }

        if (str_starts_with($v, '+63')) {
            $v = '09'.substr($v, 3);
        } elseif (str_starts_with($v, '63') && strlen($v) === 12) {
            $v = '0'.substr($v, 2);
        }

        $v = preg_replace('/\D/', '', $v);

        if ($v !== '' && $v[0] !== '0') {
            $v = '0'.$v;
        }

        if (strlen($v) > 1 && $v[1] !== '9') {
            $v = '09'.substr($v, 2);
        }

        $this->contactno = substr($v, 0, 11);
    }

    /*
    |--------------------------------------------------------------------------
    | ACTIVATION MODAL
    |--------------------------------------------------------------------------
    */

    public function openActivationModal(int $userID, SatelliteMemberService $service): void
    {
        if (! Modules::can(Modules::SATELLITE_MEMBERS, 'update')) {
            $this->dispatch('swal:error', [
                'title' => 'Not Allowed',
                'text' => 'You do not have permission to activate satellite members.',
            ]);

            return;
        }

        $member = $this->satelliteMember($userID);

        if (! $member) {
            $this->dispatch('swal:error', [
                'title' => 'Invalid Member',
                'text' => 'The selected user is not a satellite member.',
            ]);

            return;
        }

        if ($member->activations()->whereIn('status', ['Pending', 'Approved'])->exists()) {
            $this->dispatch('swal:error', [
                'title' => 'Already Activated',
                'text' => 'This satellite member already has a pending or approved activation.',
            ]);

            return;
        }

        $this->resetValidation();
        $this->loadPaymentSettings();

        $satellite = Satellite::where('UserID', $member->UserID)
            ->latest('satelliteID')
            ->first();

        $this->activationUserID = (int) $member->UserID;
        $this->activationMember = $member->load('beneficiaries');
        $this->activationSatellite = $satellite;
        $this->activationTypeID = $satellite ? (int) $satellite->satellite_typeID : null;
        $this->activationSponsorID = $this->defaultSponsorID($member);
        $this->classificationEmploymentType = $member->employment_type_id
            ? (int) $member->employment_type_id
            : null;
        $this->classificationMemberType = $member->member_type_id
            ? (int) $member->member_type_id
            : null;
        $this->paymentMethod = 'Cash';
        $this->paymentReference = '';
        $this->loadPaymentDetails();
        $this->loadActivationBeneficiaries($member);
        $this->activationStep = 1;
        $this->showActivationModal = true;
    }

    public function closeActivationModal(): void
    {
        $this->showActivationModal = false;
        $this->activationUserID = null;
        $this->activationMember = null;
        $this->activationSatellite = null;
        $this->activationSponsorID = null;
        $this->activationStep = 1;
        $this->paymentReference = '';
    }

    private function defaultSponsorID(User $member): ?int
    {
        $code = trim((string) $member->uplineCode);

        if ($code === '') {
            return null;
        }

        return User::whereIn('RoleID', SatelliteMemberService::SPONSOR_ROLE_IDS)
            ->where('referralCode', $code)
            ->where('status', 'Active')
            ->value('UserID');
    }

    /*
    |--------------------------------------------------------------------------
    | PAYMENT SETTINGS (same flags as the normal member activation modal)
    |--------------------------------------------------------------------------
    */

    private function setting(string $name, $default = null)
    {
        return Setting::where('name', $name)->value('value') ?? $default;
    }

    private function settingFlag(string $name): bool
    {
        return filter_var($this->setting($name, 'false'), FILTER_VALIDATE_BOOLEAN);
    }

    private function loadPaymentSettings(): void
    {
        $this->gcashEnabled = $this->settingFlag('gcash_payment_enabled');
        $this->paymayaEnabled = $this->settingFlag('paymaya_payment_enabled');
        $this->bankEnabled = $this->settingFlag('bank_payment_enabled');
        $this->gcashConvenienceFeeEnabled = $this->settingFlag('gcash_convenience_fee_enabled');
        $this->paymayaConvenienceFeeEnabled = $this->settingFlag('paymaya_convenience_fee_enabled');
    }

    public function updatedPaymentMethod(): void
    {
        $this->loadPaymentDetails();
        $this->resetValidation('paymentReference');
    }

    private function loadPaymentDetails(): void
    {
        $this->gcashName = '';
        $this->gcashNumber = '';
        $this->paymayaName = '';
        $this->paymayaNumber = '';
        $this->bankName = '';
        $this->bankAccountName = '';
        $this->bankAccountNumber = '';

        if ($this->paymentMethod === 'GCash') {
            $this->gcashNumber = (string) ($this->setting('gcash_number1') ?? $this->setting('gcash_number', ''));
            $this->gcashName = (string) $this->setting('gcash_number1_name', '');
        } elseif ($this->paymentMethod === 'Maya') {
            $this->paymayaNumber = (string) $this->setting('paymaya_account_number', '');
            $this->paymayaName = (string) $this->setting('paymaya_account_name', '');
        } elseif ($this->paymentMethod === 'Bank Transfer') {
            $this->bankName = (string) $this->setting('bank_name', '');
            $this->bankAccountName = (string) $this->setting('bank_account_name', '');
            $this->bankAccountNumber = (string) $this->setting('bank_account_number', '');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | ACTIVATION BENEFICIARIES
    |--------------------------------------------------------------------------
    */

    private function loadActivationBeneficiaries(User $member): void
    {
        $rows = $member->beneficiaries()
            ->where('status', true)
            ->orderBy('BeneficiaryID')
            ->take(3)
            ->get()
            ->values();

        $this->activationBeneficiaries = [];

        for ($i = 0; $i < 3; $i++) {
            $this->activationBeneficiaries[] = [
                'fullname' => $rows[$i]->fullname ?? '',
                'birthdate' => $rows[$i]->birthdate ?? '',
                'relationship' => $rows[$i]->relationship ?? '',
            ];
        }
    }

    public function clearActivationBeneficiary(int $index): void
    {
        if (isset($this->activationBeneficiaries[$index])) {
            $this->activationBeneficiaries[$index] = ['fullname' => '', 'relationship' => '', 'birthdate' => ''];
        }
    }

    private function validateActivationBeneficiaries(): bool
    {
        foreach ($this->activationBeneficiaries as $index => $row) {
            $fullname = trim((string) ($row['fullname'] ?? ''));
            $birthdate = trim((string) ($row['birthdate'] ?? ''));
            $relationship = trim((string) ($row['relationship'] ?? ''));

            if ($fullname === '' && $birthdate === '' && $relationship === '') {
                continue;
            }

            if ($fullname === '' || $birthdate === '' || $relationship === '') {
                $this->dispatch('swal:error', [
                    'title' => 'Beneficiary ' . ($index + 1) . ' Incomplete',
                    'text' => 'A filled beneficiary needs a full name, birthdate and relationship.',
                ]);

                return false;
            }
        }

        return true;
    }

    private function saveActivationBeneficiaries(User $member): void
    {
        foreach ($this->activationBeneficiaries as $row) {
            $fullname = trim((string) ($row['fullname'] ?? ''));
            $birthdate = trim((string) ($row['birthdate'] ?? ''));
            $relationship = trim((string) ($row['relationship'] ?? ''));

            if ($fullname === '' || $birthdate === '') {
                continue;
            }

            $existing = Beneficiary::where('UserID', $member->UserID)
                ->where('fullname', $fullname)
                ->first();

            if ($existing) {
                $existing->update([
                    'birthdate' => $birthdate,
                    'relationship' => $relationship ?: null,
                    'status' => true,
                ]);
            } else {
                Beneficiary::create([
                    'BenefitID' => 1,
                    'UserID' => $member->UserID,
                    'fullname' => $fullname,
                    'birthdate' => $birthdate,
                    'relationship' => $relationship ?: null,
                    'status' => true,
                ]);
            }
        }
    }

    public function nextActivationStep(): void
    {
        if (! $this->validateActivationStep($this->activationStep)) {
            return;
        }

        if ($this->activationStep === 3 && ! $this->validateActivationBeneficiaries()) {
            return;
        }

        $this->activationStep = min(4, $this->activationStep + 1);
    }

    public function previousActivationStep(): void
    {
        $this->activationStep = max(1, $this->activationStep - 1);
    }

    private function activationStepRules(int $step): array
    {
        return match ($step) {
            1 => [
                'activationTypeID' => [
                    'required',
                    'integer',
                    Rule::exists('satellite_types', 'SatelliteTypeID')->where('status', 'Active'),
                ],
                'activationSponsorID' => [
                    'required',
                    'integer',
                    Rule::exists('users', 'UserID')->whereIn('RoleID', SatelliteMemberService::SPONSOR_ROLE_IDS),
                ],
            ],
            2 => [
                'paymentMethod' => ['required', Rule::in($this->enabledPaymentMethods())],
                'paymentReference' => [
                    Rule::requiredIf($this->paymentMethod !== 'Cash'),
                    'nullable',
                    'string',
                    'max:100',
                ],
            ],
            3 => [
                'classificationEmploymentType' => [
                    'nullable',
                    'integer',
                    Rule::exists('employment_types', 'employment_type_id'),
                ],
                'classificationMemberType' => [
                    'nullable',
                    'integer',
                    Rule::exists('member_types', 'member_type_id')->where('status', 'Active'),
                ],
            ],
            default => [],
        };
    }

    /** @return array<int, string> */
    private function enabledPaymentMethods(): array
    {
        $methods = ['Cash'];

        if ($this->gcashEnabled) {
            $methods[] = 'GCash';
        }

        if ($this->paymayaEnabled) {
            $methods[] = 'Maya';
        }

        if ($this->bankEnabled) {
            $methods[] = 'Bank Transfer';
        }

        return $methods;
    }

    private function validateActivationStep(int $step): bool
    {
        if ($step >= 4) {
            return true;
        }

        try {
            $this->validate($this->activationStepRules($step));

            return true;
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->dispatch('swal:error', [
                'title' => 'Missing Information',
                'text' => $e->validator->errors()->first(),
            ]);

            return false;
        }
    }

    public function bookActivation(SatelliteMemberService $service): void
    {
        if (! Modules::can(Modules::SATELLITE_MEMBERS, 'update')) {
            $this->dispatch('swal:error', [
                'title' => 'Not Allowed',
                'text' => 'You do not have permission to activate satellite members.',
            ]);

            return;
        }

        if (! $this->activationUserID) {
            $this->dispatch('swal:error', [
                'title' => 'No Member Selected',
                'text' => 'Open the activation form from the table first.',
            ]);

            return;
        }

        foreach ([1, 2, 3] as $step) {
            if (! $this->validateActivationStep($step)) {
                $this->activationStep = $step;

                return;
            }
        }

        if (! $this->validateActivationBeneficiaries()) {
            $this->activationStep = 3;

            return;
        }

        $member = $this->satelliteMember((int) $this->activationUserID);

        if (! $member) {
            $this->dispatch('swal:error', [
                'title' => 'Invalid Member',
                'text' => 'The selected user is not a satellite member.',
            ]);

            return;
        }

        $sponsor = User::whereIn('RoleID', SatelliteMemberService::SPONSOR_ROLE_IDS)
            ->where('UserID', $this->activationSponsorID)
            ->where('status', 'Active')
            ->first();

        if (! $sponsor) {
            $this->dispatch('swal:error', [
                'title' => 'Invalid Sponsor',
                'text' => 'Choose the member this satellite goes under.',
            ]);

            return;
        }

        try {
            $satellite = Satellite::where('UserID', $member->UserID)
                ->latest('satelliteID')
                ->first();

            if (! $satellite) {
                $satellite = Satellite::create([
                    'satellite_name' => trim($member->firstname.' '.$member->lastname),
                    'address' => $member->address,
                    'UserID' => $member->UserID,
                    'satellite_typeID' => (int) $this->activationTypeID,
                ]);
            } elseif ((int) $satellite->satellite_typeID !== (int) $this->activationTypeID) {
                $satellite->update([
                    'satellite_typeID' => (int) $this->activationTypeID,
                ]);
            }

            $this->activationSatellite = $satellite;

            $member->update([
                'SatelliteID' => (int) $satellite->satelliteID,
                'employment_type_id' => $this->classificationEmploymentType ?: null,
                'member_type_id' => $this->classificationMemberType ?: null,
                'uplineCode' => trim((string) $sponsor->referralCode) ?: null,
                'BranchID' => $sponsor->BranchID,
            ]);

            $this->saveActivationBeneficiaries($member);

            $activation = $service->activate($member->UserID, [
                'payment_method' => $this->paymentMethod,
                'payment_reference' => $this->paymentReference,
            ]);

            if (! $activation) {
                $this->dispatch('swal:error', [
                    'title' => 'Cannot activate',
                    'text' => 'This satellite member has no open package to activate.',
                ]);

                return;
            }

            $this->closeActivationModal();

            $this->dispatch('swal:success', [
                'title' => 'Activation booked',
                'text' => 'A Pending activation for ₱'.number_format((float) $activation->amount, 2).' is waiting for approval.',
            ]);
        } catch (\Throwable $e) {
            Log::error('Satellite activation booking failed.', [
                'error' => $e->getMessage(),
                'line' => $e->getLine(),
            ]);

            $this->dispatch('swal:error', [
                'title' => 'Activation failed',
                'text' => 'Something went wrong while booking the satellite activation.',
            ]);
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
        $this->validateStep(3);

        // Beneficiaries are optional — blank rows are simply not saved.
        $filled = array_filter(
            $this->beneficiaries,
            fn ($row) => filled($row['fullname'] ?? null)
        );

        $beneficiaries = array_values($filled);

        try {
            $member = $service->createApplication([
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
        $this->beneficiaries = [
            ['fullname' => '', 'relationship' => '', 'birthdate' => ''],
            ['fullname' => '', 'relationship' => '', 'birthdate' => ''],
            ['fullname' => '', 'relationship' => '', 'birthdate' => ''],
        ];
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

        $this->loadFreeMemberRows((int) $satellite->satelliteID);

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

    /**
     * Reloads the free members listed in the modal.
     */
    private function loadFreeMemberRows(int $satelliteID): void
    {
        $this->freeMemberRows = User::query()
            ->where('SatelliteID', $satelliteID)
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
    }

    /**
     * Changes a free member's account status (Active / Inactive) from the modal.
     * This only touches users.status — the activation record is left untouched.
     */
    public function setFreeMemberStatus(int $userID, string $status): void
    {
        if (! Modules::can(Modules::SATELLITE_MEMBERS, 'update')) {
            $this->dispatch('swal:error', [
                'title' => 'Not Allowed',
                'text' => 'You do not have permission to update free members.',
            ]);

            return;
        }

        $satellite = $this->freeMembersUserID
            ? Satellite::where('UserID', $this->freeMembersUserID)->first()
            : null;

        if (! $satellite) {
            $this->dispatch('swal:error', [
                'title' => 'No satellite record',
                'text' => 'The selected satellite could not be found.',
            ]);

            return;
        }

        $free = User::where('UserID', $userID)
            ->where('SatelliteID', $satellite->satelliteID)
            ->where('isFree', true)
            ->first();

        if (! $free) {
            $this->dispatch('swal:error', [
                'title' => 'Not Found',
                'text' => 'This free member does not belong to the selected satellite.',
            ]);

            return;
        }

        $status = ucfirst(strtolower(trim($status)));

        if (! in_array($status, ['Active', 'Inactive'], true)) {
            $this->dispatch('swal:error', [
                'title' => 'Invalid Status',
                'text' => 'Account status must be Active or Inactive.',
            ]);

            return;
        }

        $free->status = $status;
        $free->save();

        Log::info('Free member account status changed from Satellite Members page.', [
            'UserID' => $free->UserID,
            'status' => $free->status,
            'updated_by' => Auth::id(),
        ]);

        $this->loadFreeMemberRows((int) $satellite->satelliteID);

        $this->dispatch('swal:success', [
            'title' => 'Status Updated',
            'text' => "{$free->username}'s account status is now {$free->status}.",
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | MEMBER ACTIONS (same set as the Member Registry table)
    |--------------------------------------------------------------------------
    */

    private function satelliteMember(int $userID): ?User
    {
        return User::where('UserID', $userID)
            ->where('RoleID', SatelliteMemberService::ROLE_SATELLITE_MEMBER)
            ->first();
    }

    public function viewMember(int $userID): void
    {
        if (! Modules::can(Modules::SATELLITE_MEMBERS, 'read')) {
            return;
        }

        $member = $this->satelliteMember($userID);

        if (! $member) {
            $this->dispatch('swal:error', [
                'title' => 'Invalid Member',
                'text' => 'The selected user is not a satellite member.',
            ]);

            return;
        }

        $this->dispatch('open-view-member', UserID: (int) $member->UserID);
    }

    public function editMember(int $userID): void
    {
        if (! Modules::can(Modules::SATELLITE_MEMBERS, 'update')) {
            return;
        }

        $member = $this->satelliteMember($userID);

        if (! $member) {
            $this->dispatch('swal:error', [
                'title' => 'Invalid Member',
                'text' => 'The selected user is not a satellite member.',
            ]);

            return;
        }

        $this->dispatch('open-update-member', UserID: (int) $member->UserID);
    }

    public function openBeneficiaries(int $userID): void
    {
        if (! Modules::can(Modules::SATELLITE_MEMBERS, 'update')) {
            return;
        }

        $member = $this->satelliteMember($userID);

        if (! $member) {
            $this->dispatch('swal:error', [
                'title' => 'Invalid Member',
                'text' => 'The selected user is not a satellite member.',
            ]);

            return;
        }

        $this->dispatch('open-beneficiary-modal', UserID: (int) $member->UserID);
    }

    public function openWithdrawalModal(int $userID): void
    {
        if (! Modules::can(Modules::SATELLITE_MEMBERS, 'update')) {
            $this->dispatch('swal:error', [
                'title' => 'Not Allowed',
                'text' => 'You do not have permission to create a withdrawal request.',
            ]);

            return;
        }

        $member = $this->satelliteMember($userID);

        if (! $member) {
            $this->dispatch('swal:error', [
                'title' => 'Invalid Member',
                'text' => 'The selected user is not a satellite member.',
            ]);

            return;
        }

        if (! $this->isWithdrawalActive()) {
            $this->dispatch('swal:error', [
                'title' => 'Withdrawals Unavailable',
                'text' => 'Withdrawals are currently disabled by the administrator.',
            ]);

            return;
        }

        $window = $this->withdrawalWindow();

        if (! $window['open']) {
            $this->dispatch('swal:error', [
                'title' => 'Withdrawal Window Closed',
                'text' => $window['message'],
            ]);

            return;
        }

        $this->dispatch('open-admin-withdrawal-modal', userID: (int) $member->UserID);
    }

    public function isWithdrawalActive(): bool
    {
        return filter_var(
            Setting::where('name', 'activate_withdrawal')->value('value'),
            FILTER_VALIDATE_BOOLEAN
        );
    }

    public function withdrawalWindow(): array
    {
        return app(WithdrawalWindowService::class)->status();
    }

    private function passwordPolicy(): array
    {
        $applied = Password::default()->appliedRules();

        return [
            'min' => (int) $applied['min'],
            'mixedCase' => (bool) $applied['mixedCase'],
            'letters' => (bool) $applied['letters'],
            'numbers' => (bool) $applied['numbers'],
            'symbols' => (bool) $applied['symbols'],
            'uncompromised' => (bool) $applied['uncompromised'],
        ];
    }

    private function passwordPolicyHint(array $policy): string
    {
        $parts = ['at least '.$policy['min'].' characters'];

        if ($policy['mixedCase']) {
            $parts[] = 'uppercase and lowercase letters';
        } elseif ($policy['letters']) {
            $parts[] = 'letters';
        }

        if ($policy['numbers']) {
            $parts[] = 'numbers';
        }

        if ($policy['symbols']) {
            $parts[] = 'symbols';
        }

        return 'Must contain '.implode(', ', $parts).'.';
    }

    public function promptMemberPasswordReset(int $userID): void
    {
        if (! Modules::can(Modules::SATELLITE_MEMBERS, 'update')) {
            $this->dispatch('swal:error', [
                'title' => 'Not Allowed',
                'text' => 'You do not have permission to reset member passwords.',
            ]);

            return;
        }

        $member = $this->satelliteMember($userID);

        if (! $member) {
            $this->dispatch('swal:error', [
                'title' => 'Invalid Member',
                'text' => 'The selected user is not a satellite member.',
            ]);

            return;
        }

        $policy = $this->passwordPolicy();

        $this->dispatch(
            'set-member-password',
            id: $member->UserID,
            name: trim(($member->firstname ?? '').' '.($member->lastname ?? '')),
            policy: $policy,
            hint: $this->passwordPolicyHint($policy),
        );
    }

    public function resetMemberPassword(int $userID, string $password): void
    {
        if (! Modules::can(Modules::SATELLITE_MEMBERS, 'update')) {
            $this->dispatch('swal:error', [
                'title' => 'Not Allowed',
                'text' => 'You do not have permission to reset member passwords.',
            ]);

            return;
        }

        $member = $this->satelliteMember($userID);

        if (! $member) {
            $this->dispatch('swal:error', [
                'title' => 'Invalid Member',
                'text' => 'The selected user is not a satellite member.',
            ]);

            return;
        }

        $validator = Validator::make(
            ['password' => $password],
            ['password' => ['required', 'string', Password::default()]]
        );

        if ($validator->fails()) {
            $this->dispatch('swal:error', [
                'title' => 'Password Requirements Not Met',
                'text' => $validator->errors()->first('password'),
            ]);

            return;
        }

        try {
            $member->update(['password' => $password]);

            Log::info('Admin reset satellite member password', [
                'member_user_id' => $member->UserID,
                'reset_by' => Auth::id(),
            ]);

            $emailSent = false;

            if (filled($member->email)) {
                try {
                    Mail::to($member->email)->send(
                        new PasswordResetConfirmation($member, $password)
                    );

                    $emailSent = true;
                } catch (\Throwable $e) {
                    Log::error('Failed to email satellite member about password reset', [
                        'member_user_id' => $member->UserID,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $name = trim(($member->firstname ?? '').' '.($member->lastname ?? ''));

            $text = $emailSent
                ? "{$name}'s password has been changed successfully. A confirmation email containing the new password was sent to {$member->email}."
                : "{$name}'s password has been changed successfully to: {$password}. No email is on file, so please share the new password with the member.";

            $this->dispatch('swal:success', [
                'title' => 'Password Updated!',
                'text' => $text,
            ]);
        } catch (\Throwable $e) {
            Log::error('Satellite member password reset failed', [
                'member_user_id' => $member->UserID,
                'error' => $e->getMessage(),
            ]);

            $this->dispatch('swal:error', [
                'title' => 'Error',
                'text' => 'Something went wrong while updating the password.',
            ]);
        }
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
            'memberTypes' => \App\Models\MemberType::where('status', 'Active')->orderBy('name')->get(),
            'activationTypes' => $this->showActivationModal ? $service->satelliteTypes() : collect(),
            'activationSponsors' => $this->showActivationModal ? $service->sponsors() : collect(),
            'activationQuote' => $this->showActivationModal ? $service->quote($this->activationTypeID) : null,
            'quote' => $quote,
            'members' => $members,
            'isWithdrawalActive' => $this->isWithdrawalActive(),
            'withdrawalWindow' => $this->withdrawalWindow(),
            'canRead' => Modules::can(Modules::SATELLITE_MEMBERS, 'read'),
            'canUpdate' => Modules::can(Modules::SATELLITE_MEMBERS, 'update'),
        ]);
    }
}
