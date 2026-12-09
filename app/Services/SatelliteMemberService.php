<?php

namespace App\Services;

use App\Models\Activation;
use App\Models\ActivationHistory;
use App\Models\Beneficiary;
use App\Models\Ledger;
use App\Models\MembershipFee;
use App\Models\Satellite;
use App\Models\SatelliteType;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Satellite Member (RoleID 12) applications and their money.
 *
 * A satellite member is a normal `users` row — RoleID 12, uplineCode set to
 * the sponsor picked from the RoleID 5 / 6 / 7 operations managers. Its
 * users.SatelliteID is the satellite TYPE (Bronze 1 / Silver 2 / Gold 3), so
 * several satellites of one package share that ID; the satellites row still
 * records the individual satellite and its type.
 *
 * Creating an application only writes the user (status Inactive). The table's
 * Activate button then books a Pending activation for the package price
 * (satellite_types.amount).
 *
 * Approving the activation writes, all Completed:
 *
 *   MF  the member's own per-fee breakdown (1,999 at the time of writing)
 *   SF  the package price minus every membership fee it covered
 *       (free_members + 1 memberships) — Bronze 75,000 − 21 × 1,999 = 33,021
 *   DR / TX / PF  the sponsor's one-off share of the satellite membership
 *   OV  one entry per free member, 50 / 40 / 30 / 20 / 10 down the sponsor's
 *       upline, each net of the 10% tax
 *
 * and provisions the free members (RoleID 8, users.isFree = 1). Their
 * accounts stay Inactive until they are used, but their activation is already
 * Approved and their MF ledger rows Completed — the satellite package paid
 * for them, so approving a free member later only switches the account on.
 *
 * Each free member also books the satellite commissions up-front, 50 each,
 * Completed with a wallet row for the satellite member:
 *
 *   SDC  Satellite Direct Commission
 *   SPF  Satellite Provident Fund
 *
 * SOC (Satellite Override Commission, 50 flat per level) is paid later, when
 * one of those free members invites a member — see
 * ActivationApprovalService::processUplineCommissions().
 */
class SatelliteMemberService
{
    public const ROLE_SATELLITE_MEMBER = 12;

    public const ROLE_FREE_MEMBER = 8;

    /** Operations managers a satellite member can choose as its sponsor. */
    public const SPONSOR_ROLE_IDS = [5, 6, 7];

    private const OV_RATES = [
        2 => 50.00,
        3 => 40.00,
        4 => 30.00,
        5 => 20.00,
        6 => 10.00,
    ];

    /** Direct Referral fee fallback (same as ActivationApprovalService). */
    private const DR_FEE = 400.00;

    private const PF_AMOUNT = 50.00;

    /*
    |--------------------------------------------------------------------------
    | LOOKUPS
    |--------------------------------------------------------------------------
    */

    public function satelliteTypes()
    {
        return SatelliteType::query()
            ->where('status', 'Active')
            ->orderBy('amount')
            ->get();
    }

    public function sponsors()
    {
        return User::query()
            ->whereIn('RoleID', self::SPONSOR_ROLE_IDS)
            ->where('status', 'Active')
            ->orderBy('RoleID')
            ->get();
    }

    public function membershipFees()
    {
        return MembershipFee::query()
            ->where('VID', 1)
            ->orderBy('FeeID')
            ->get();
    }

    public function membershipTotal(): float
    {
        return round((float) $this->membershipFees()->sum('Cost'), 2);
    }

    /**
     * The satellite fee a package carries: the member's own membership fee
     * plus one membership fee for every free member it brings.
     */
    public function satelliteFee(float $membershipTotal, int $freeMembers): float
    {
        return round($membershipTotal * ($freeMembers + 1), 2);
    }

    /**
     * Everything the review step needs for one package.
     */
    public function quote(?int $satelliteTypeID): array
    {
        $type = $satelliteTypeID ? SatelliteType::find($satelliteTypeID) : null;
        $membershipTotal = $this->membershipTotal();
        $freeMembers = (int) ($type?->free_members ?? 0);
        $amount = (float) ($type?->amount ?? 0);
        $covered = $this->satelliteFee($membershipTotal, $freeMembers);

        return [
            'type' => $type,
            'membership_total' => $membershipTotal,
            'free_members' => $freeMembers,
            'covered' => $covered,
            'satellite_fee' => round(max(0, $amount - $covered), 2),
            'amount' => $amount,
        ];
    }

    /**
     * Everything the review modal shows before an approval is confirmed:
     * the package, its owner and sponsor, the money that will be booked and
     * the number of free members that will be created.
     *
     * @return array<string, mixed>|null
     */
    public function reviewFor(int $userID): ?array
    {
        $member = User::find($userID);

        if (! $member) {
            return null;
        }

        $activation = Activation::query()
            ->where('UserID', $userID)
            ->where('status', 'Pending')
            ->latest('ActivationID')
            ->first();

        $satellite = Satellite::where('UserID', $userID)->first();
        $type = SatelliteType::find((int) ($satellite?->satellite_typeID ?? 0));

        $membershipTotal = $this->membershipTotal();
        $freeMembers = (int) ($type?->free_members ?? 0);
        $amount = (float) ($activation?->amount ?? $type?->amount ?? 0);
        $covered = $this->satelliteFee($membershipTotal, $freeMembers);

        $existingFree = $satellite
            ? User::where('SatelliteID', $satellite->satelliteID)->where('isFree', true)->count()
            : 0;

        $sdc = round((float) config('satellite.commissions.SDC'), 2) * $freeMembers;
        $spf = round((float) config('satellite.commissions.SPF'), 2) * $freeMembers;

        $sponsor = $activation
            ? $this->sponsorFor($activation)
            : User::where('referralCode', trim((string) $member->uplineCode))->first();

        // Only the OV levels the sponsor's upline chain actually reaches,
        // mirroring payFreeMemberOV() so the review matches what is booked.
        $ov = [];
        $code = trim((string) $sponsor?->uplineCode);
        $level = 2;

        while ($code !== '' && $level <= 6) {
            $upline = User::where('referralCode', $code)->first();

            if (! $upline) {
                break;
            }

            $rate = self::OV_RATES[$level] ?? 0;

            if ($rate > 0) {
                $ov[] = [
                    'level' => $level,
                    'name' => trim($upline->firstname.' '.$upline->lastname),
                    'per_member' => round($rate * 0.90, 2),
                    'total' => round($rate * 0.90 * $freeMembers, 2),
                ];
            }

            $code = trim((string) $upline->uplineCode);
            $level++;
        }

        return [
            'member' => $member,
            'activation' => $activation,
            'satellite' => $satellite,
            'type' => $type,
            'amount' => $amount,
            'membership_total' => $membershipTotal,
            'free_members' => $freeMembers,
            'covered' => $covered,
            'satellite_fee' => round(max(0, $amount - $covered), 2),
            'existing_free_members' => $existingFree,
            'sponsor' => $sponsor,
            'sdc' => $sdc,
            'spf' => $spf,
            'dr' => round(self::DR_FEE * 0.90, 2),
            'pf' => self::PF_AMOUNT,
            'ov' => $ov,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | APPLICATION
    |--------------------------------------------------------------------------
    */

    /**
     * Creates the RoleID 12 user and its satellite row. No activation yet:
     * the members table's Activate button books the package price in a
     * second, separate step (activate()).
     *
     * users.SatelliteID carries the satellite TYPE (Bronze = 1, Silver = 2,
     * Gold = 3), not the satellites row, so every satellite of the same
     * package shares that ID.
     */
    public function createApplication(array $data): User
    {
        return DB::transaction(function () use ($data) {
            // The package and the sponsor are chosen later, in the activation
            // modal, so both are optional when the account is created.
            $type = filled($data['satellite_type_id'] ?? null)
                ? SatelliteType::find($data['satellite_type_id'])
                : null;

            $sponsor = filled($data['sponsor_user_id'] ?? null)
                ? User::find($data['sponsor_user_id'])
                : null;

            $user = User::create([
                'username' => $data['username'],
                'password' => $data['password'],
                'firstname' => $data['firstname'],
                'middlename' => $data['middlename'] ?? null,
                'lastname' => $data['lastname'],
                'email' => filled($data['email'] ?? null) ? $data['email'] : null,
                'contactno' => $data['contactno'] ?? null,
                'address' => $data['address'] ?? null,
                'birthdate' => $data['birthdate'] ?? null,
                'gender' => $data['gender'] ?? null,
                'civilstatus' => $data['civilstatus'] ?? null,
                'employment_type_id' => $data['employment_type_id'] ?? null,
                'member_type_id' => $data['member_type_id'] ?? 1,
                'BranchID' => $sponsor?->BranchID,
                'referralCode' => $this->uniqueReferralCode(),
                'uplineCode' => $sponsor ? (trim((string) $sponsor->referralCode) ?: null) : null,
                'RoleID' => self::ROLE_SATELLITE_MEMBER,
                'position' => 'Satellite Member',
                'status' => 'Inactive',
                // 0 = no satellite row yet; it is created when the
                // activation is booked from the activation modal.
                'SatelliteID' => 0,
            ]);

            $satellite = $type
                ? Satellite::create([
                    'satellite_name' => trim($data['firstname'].' '.$data['lastname']),
                    'address' => $data['address'] ?? null,
                    'UserID' => $user->UserID,
                    'satellite_typeID' => $type->SatelliteTypeID,
                ])
                : null;

            foreach (($data['beneficiaries'] ?? []) as $beneficiary) {
                // beneficiaries.birthdate is NOT NULL in the schema, so a row
                // without one is skipped instead of failing the whole filing.
                if (blank($beneficiary['fullname'] ?? null) || blank($beneficiary['birthdate'] ?? null)) {
                    continue;
                }

                Beneficiary::create([
                    'UserID' => $user->UserID,
                    'fullname' => $beneficiary['fullname'],
                    'birthdate' => $beneficiary['birthdate'],
                    'relationship' => $beneficiary['relationship'] ?? null,
                    'status' => 1,
                ]);
            }

            Log::info('Satellite member created.', [
                'UserID' => $user->UserID,
                'satelliteID' => $satellite?->satelliteID,
                'satellite_typeID' => $type?->SatelliteTypeID,
                'SatelliteID' => $user->SatelliteID,
                'sponsor_UserID' => $sponsor?->UserID,
            ]);

            return $user;
        });
    }

    /**
     * Books the Pending activation of an already-created satellite member
     * for its package price (Bronze 75,000 / Silver 150,000 / Gold 250,000).
     */
    public function activate(int $userID, array $options = []): ?Activation
    {
        $paymentMethod = (string) ($options['payment_method'] ?? 'Cash');

        if (! in_array($paymentMethod, ['Cash', 'GCash', 'Maya', 'Bank Transfer'], true)) {
            $paymentMethod = 'Cash';
        }

        $isOnline = $paymentMethod !== 'Cash';

        return DB::transaction(function () use ($userID, $paymentMethod, $isOnline, $options) {
            $member = User::where('UserID', $userID)->lockForUpdate()->first();

            if (! $member || (int) $member->RoleID !== self::ROLE_SATELLITE_MEMBER) {
                return null;
            }

            $satellite = Satellite::where('UserID', $member->UserID)
                ->latest('satelliteID')
                ->first();

            $type = $satellite
                ? SatelliteType::find((int) $satellite->satellite_typeID)
                : null;

            if (! $satellite || ! $type) {
                return null;
            }

            $alreadyWaiting = Activation::query()
                ->where('UserID', $member->UserID)
                ->whereIn('status', ['Pending', 'Approved'])
                ->exists();

            if ($alreadyWaiting) {
                return null;
            }

            $activation = Activation::create([
                'UserID' => $member->UserID,
                'satelliteID' => $satellite->satelliteID,
                'VID' => 1,
                'employment_type_id' => $member->employment_type_id,
                'member_type_id' => $member->member_type_id ?: 1,
                'amount' => $type->amount,
                'type' => $isOnline ? 'O' : 'W',
                'payment_method' => $paymentMethod,
                'payment_reference' => $isOnline
                    ? (trim((string) ($options['payment_reference'] ?? '')) ?: null)
                    : null,
                'upline_code' => trim((string) $member->uplineCode),
                'ProcessedBy' => Auth::id(),
                'status' => 'Pending',
                'isFree' => false,
            ]);

            Log::info('Satellite activation booked.', [
                'UserID' => $member->UserID,
                'ActivationID' => $activation->ActivationID,
                'satellite_typeID' => $type->SatelliteTypeID,
                'amount' => $type->amount,
            ]);

            return $activation;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | APPROVAL
    |--------------------------------------------------------------------------
    */

    public function approve(int $activationID): bool
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        ignore_user_abort(true);

        try {
            DB::transaction(function () use ($activationID) {
                $activation = Activation::where('ActivationID', $activationID)
                    ->lockForUpdate()
                    ->first();

                if (! $activation || $activation->status !== 'Pending') {
                    throw new \RuntimeException('Activation is no longer pending.');
                }

                $member = User::where('UserID', $activation->UserID)
                    ->lockForUpdate()
                    ->first();

                if (! $member) {
                    throw new \RuntimeException('Satellite member not found.');
                }

                $satellite = Satellite::find((int) $activation->satelliteID);
                $type = $satellite
                    ? SatelliteType::find((int) $satellite->satellite_typeID)
                    : null;

                $activation->update(['status' => 'Approved']);

                ActivationHistory::create([
                    'ActivationID' => $activation->ActivationID,
                    'AdminID' => Auth::id(),
                    'status' => 'Approved',
                    'remarks' => 'Satellite membership approved.',
                ]);

                $member->update([
                    'status' => 'Active',
                    'RoleID' => self::ROLE_SATELLITE_MEMBER,
                    'SatelliteID' => $type?->SatelliteTypeID ?? $member->SatelliteID,
                ]);

                /* Membership fee breakdown (the member's own 1,999) -------- */
                $fees = $this->membershipFees();
                $membershipTotal = round((float) $fees->sum('Cost'), 2);

                foreach ($fees as $fee) {
                    Ledger::create([
                        'RefID' => $fee->FeeID,
                        'amount' => $fee->Cost,
                        'Source' => 'MF',
                        'ActivationID' => $activation->ActivationID,
                        'status' => 'Completed',
                    ]);
                }

                /* Free members (they are paid from the package) ------------ */
                $provisioned = $this->provisionFreeMembers(
                    $activation,
                    $satellite,
                    $type,
                    $membershipTotal
                );

                /* Satellite fee -------------------------------------------
                | The package price minus every membership fee it already
                | covered (the member + its free members).
                | Bronze 75,000 − (21 × 1,999) = 33,021
                */
                $covered = round($membershipTotal * ($provisioned + 1), 2);
                $satelliteFee = round(max(0, (float) $activation->amount - $covered), 2);

                if ($satelliteFee > 0) {
                    Ledger::create([
                        'RefID' => $member->UserID,
                        'amount' => $satelliteFee,
                        'Source' => 'SF',
                        'ActivationID' => $activation->ActivationID,
                        'status' => 'Completed',
                    ]);
                }

                /* Sponsor + upline stack ---------------------------------- */
                $sponsor = $this->sponsorFor($activation);

                if ($sponsor) {
                    $this->paySponsorCommissions($activation, $sponsor);
                    $this->payFreeMemberOV($activation, $sponsor, $provisioned);
                }

                Log::info('Satellite member approved.', [
                    'ActivationID' => $activation->ActivationID,
                    'UserID' => $member->UserID,
                    'membership_total' => $membershipTotal,
                    'covered' => $covered,
                    'satellite_fee' => $satelliteFee,
                    'free_members_provisioned' => $provisioned,
                ]);
            });

            return true;
        } catch (\Throwable $e) {
            Log::error('Satellite member approval failed.', [
                'ActivationID' => $activationID,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | FREE MEMBERS
    |--------------------------------------------------------------------------
    */

    /**
     * Creates the free members of a package: RoleID 8, Inactive (the account
     * is switched on later when the member wants to use it), an APPROVED
     * activation each and their membership fee rows Completed because the
     * satellite package paid for them.
     */
    public function provisionFreeMembers(
        Activation $activation,
        ?Satellite $satellite,
        ?SatelliteType $type,
        float $membershipTotal
    ): int {
        if (! $satellite || ! $type) {
            return 0;
        }

        $slots = (int) $type->free_members;

        if ($slots < 1) {
            return 0;
        }

        $alreadyProvisioned = Activation::query()
            ->where('satelliteID', $satellite->satelliteID)
            ->where('isFree', true)
            ->exists();

        if ($alreadyProvisioned) {
            return 0;
        }

        $owner = User::find($satellite->UserID);
        $uplineCode = trim((string) $owner?->referralCode);

        $prefix = preg_replace('/\s+/', '', (string) $satellite->satellite_name) ?: 'Satellite';

        if (User::where('username', $prefix.'-username-1')->exists()) {
            $prefix .= (int) $satellite->satelliteID;
        }

        $fees = $this->membershipFees();
        $provisioned = 0;

        // activation_histories.AdminID is required, so fall back to whoever
        // booked the satellite activation (or its owner) when provisioning
        // runs without a signed-in admin (CLI / queued job).
        $historyAdminID = (int) (Auth::id() ?: $activation->ProcessedBy ?: $satellite->UserID);

        for ($n = 1; $n <= $slots; $n++) {
            $free = User::create([
                'username' => "{$prefix}-username-{$n}",
                'password' => "{$prefix}-password-{$n}",
                'firstname' => "{$prefix}-firstname-{$n}",
                'lastname' => "{$prefix}-lastname-{$n}",
                'referralCode' => $this->uniqueReferralCode(),
                'uplineCode' => $uplineCode === '' ? null : $uplineCode,
                'RoleID' => self::ROLE_FREE_MEMBER,
                'SatelliteID' => $satellite->satelliteID,
                'BranchID' => $owner?->BranchID,
                'employment_type_id' => $owner?->employment_type_id,
                'member_type_id' => $owner?->member_type_id ?: 1,
                'position' => 'Satellite Free Member',
                'status' => 'Inactive',
                'isFree' => true,
            ]);

            $freeActivation = Activation::create([
                'UserID' => $free->UserID,
                'satelliteID' => $satellite->satelliteID,
                'VID' => $activation->VID ?? 1,
                'employment_type_id' => $free->employment_type_id,
                'member_type_id' => $free->member_type_id ?: 1,
                'amount' => $membershipTotal,
                'type' => 'W',
                'payment_method' => 'Cash',
                'upline_code' => $uplineCode,
                'ProcessedBy' => Auth::id(),
                'status' => 'Approved',
                'isFree' => true,
            ]);

            // The package already paid for this member, so the activation is
            // approved on the spot — record it like any other approval or the
            // free member has no activation_histories row (blank Approved
            // Date, and hasApprovedActivationHistory() stays false).
            ActivationHistory::create([
                'ActivationID' => $freeActivation->ActivationID,
                'AdminID' => $historyAdminID,
                'status' => 'Approved',
                'remarks' => 'Free member provisioned with the satellite membership.',
            ]);

            foreach ($fees as $fee) {
                Ledger::create([
                    'RefID' => $fee->FeeID,
                    'amount' => $fee->Cost,
                    'Source' => 'MF',
                    'ActivationID' => $freeActivation->ActivationID,
                    'status' => 'Completed',
                ]);
            }

            // SDC + SPF, 50 each per free member, already paid by the package.
            if ($owner) {
                foreach (['SDC', 'SPF'] as $source) {
                    $amount = round((float) config("satellite.commissions.{$source}"), 2);

                    if ($amount <= 0) {
                        continue;
                    }

                    Ledger::create([
                        'RefID' => $owner->UserID,
                        'amount' => -$amount,
                        'Source' => $source,
                        'ActivationID' => $freeActivation->ActivationID,
                        'status' => 'Completed',
                    ]);

                    Wallet::create([
                        'UserID' => $owner->UserID,
                        'ActivationID' => $freeActivation->ActivationID,
                        'amount' => $amount,
                        'source' => $source,
                        'status' => 'Active',
                    ]);
                }
            }

            $provisioned++;
        }

        Log::info('Satellite free members provisioned.', [
            'satelliteID' => $satellite->satelliteID,
            'satellite_typeID' => $type->SatelliteTypeID,
            'provisioned' => $provisioned,
        ]);

        return $provisioned;
    }

    /*
    |--------------------------------------------------------------------------
    | SPONSOR COMMISSIONS
    |--------------------------------------------------------------------------
    | The sponsor (RoleID 5 / 6 / 7) gets DR (90% of 400 = 360) + TX (10%) +
    | PF 50 once from the satellite membership itself. OV is paid per free
    | member instead — see payFreeMemberOV().
    */

    private function paySponsorCommissions(Activation $activation, User $sponsor): void
    {
        $drFee = (float) (
            $this->membershipFees()->where('FeeName', 'Direct Referral')->value('Cost')
            ?? self::DR_FEE
        );

        $drAmount = round($drFee * 0.90, 2);
        $txAmount = round($drFee * 0.10, 2);

        $this->payWalletAndLedger($sponsor->UserID, $activation->ActivationID, $drAmount, 'DR');
        $this->ledgerOnly($sponsor->UserID, $activation->ActivationID, $txAmount, 'TX');
        $this->payWalletAndLedger($sponsor->UserID, $activation->ActivationID, self::PF_AMOUNT, 'PF');
    }

    /**
     * OV for the satellite's upline, one entry per FREE MEMBER the package
     * brought: level 2 = 50, then 40 / 30 / 20 / 10 down to level 6, each
     * net of the 10% TX. 20 free members therefore pay level 2 20 × 45.
     */
    private function payFreeMemberOV(Activation $activation, User $sponsor, int $freeMembers): void
    {
        if ($freeMembers < 1) {
            return;
        }

        $code = trim((string) $sponsor->uplineCode);
        $level = 2;

        while ($code !== '' && $level <= 6) {
            $upline = User::where('referralCode', $code)->first();

            if (! $upline) {
                break;
            }

            $ovAmount = self::OV_RATES[$level] ?? 0;

            if ($ovAmount > 0) {
                $netOV = round($ovAmount * 0.90, 2);
                $ovTax = round($ovAmount * 0.10, 2);

                for ($n = 1; $n <= $freeMembers; $n++) {
                    $this->payWalletAndLedger($upline->UserID, $activation->ActivationID, $netOV, 'OV');
                    $this->ledgerOnly($upline->UserID, $activation->ActivationID, $ovTax, 'TX');
                }
            }

            $code = trim((string) $upline->uplineCode);
            $level++;
        }
    }

    private function payWalletAndLedger(
        int $userID,
        int $activationID,
        float $amount,
        string $source
    ): void {
        if ($amount <= 0) {
            return;
        }

        Wallet::create([
            'UserID' => $userID,
            'ActivationID' => $activationID,
            'amount' => $amount,
            'source' => $source,
            'status' => 'Active',
        ]);

        Ledger::create([
            'RefID' => $userID,
            'amount' => -$amount,
            'Source' => $source,
            'ActivationID' => $activationID,
            'status' => 'Completed',
        ]);
    }

    private function ledgerOnly(int $userID, int $activationID, float $amount, string $source): void
    {
        if ($amount <= 0) {
            return;
        }

        Ledger::create([
            'RefID' => $userID,
            'amount' => $amount,
            'Source' => $source,
            'ActivationID' => $activationID,
            'status' => 'Completed',
        ]);
    }

    private function sponsorFor(Activation $activation): ?User
    {
        $code = trim((string) $activation->upline_code);

        if ($code === '') {
            return null;
        }

        return User::where('referralCode', $code)->first();
    }

    /*
    |--------------------------------------------------------------------------
    | REFERRAL CODE
    |--------------------------------------------------------------------------
    */

    public function uniqueReferralCode(): string
    {
        do {
            $code = strtoupper(substr(md5(uniqid((string) mt_rand(), true)), 0, 8));
        } while (User::where('referralCode', $code)->exists());

        return $code;
    }
}
