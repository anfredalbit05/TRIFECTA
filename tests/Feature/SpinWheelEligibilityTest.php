<?php

namespace Tests\Feature;

use App\Models\Activation;
use App\Models\Ledger;
use App\Models\User;
use App\Services\SpinWheelService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SpinWheelEligibilityTest extends TestCase
{
    use RefreshDatabase;

    /** Cycle window of e.g. the September 19 draw. */
    private const START = '2026-08-19 00:00:00';

    private const END = '2026-09-18 23:59:59';

    private SpinWheelService $service;

    protected function setUp(): void
    {
        parent::setUp();

        // The users.RoleID foreign key needs its targets in place.
        $roleNames = [
            1 => 'Super Administrator',
            2 => 'CEO',
            4 => 'Admin',
            5 => 'Branch Manager - San Franz',
            6 => 'Branch Manager - Digos',
            7 => 'Branch Manager - Mati',
            8 => 'TRIFECTA Member',
        ];

        foreach ($roleNames as $RoleID => $rolename) {
            DB::table('roles')->insert([
                'RoleID' => $RoleID,
                'rolename' => $rolename,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->service = app(SpinWheelService::class);
    }

    public function test_inviters_with_an_eligible_role_appear_on_the_wheel(): void
    {
        $upline = $this->member('Uplineson', 'Uline', 'UP1', RoleID: 8);
        $first = $this->member('Downson', 'Dline', 'DN1', 'UP1', RoleID: 8);
        $second = $this->member('Otherson', 'Oline', 'OT1', 'UP1', RoleID: 5);

        $this->activate($first, 'UP1');
        $this->activate($second, 'UP1');

        $eligible = $this->eligible();

        $this->assertSame(1, $eligible->count());
        $this->assertArrayHasKey($upline->UserID, $eligible);
        $this->assertSame(2, $eligible[$upline->UserID]['invites']);
    }

    public function test_downlines_without_invites_of_their_own_never_appear(): void
    {
        $upline = $this->member('Uplineson', 'Uline', 'UP1', RoleID: 6);
        $downline = $this->member('Downson', 'Dline', 'DN1', 'UP1', RoleID: 8);

        $this->activate($downline, 'UP1');

        $eligible = $this->eligible();

        // The invited downline earns no spot — only the member who invited them does.
        $this->assertSame(1, $eligible->count());
        $this->assertArrayHasKey($upline->UserID, $eligible);
        $this->assertArrayNotHasKey($downline->UserID, $eligible);
    }

    public function test_roles_outside_five_to_eight_never_appear(): void
    {
        $admin = $this->member('Adminson', 'Admin', 'AD1', RoleID: 4);
        $downline = $this->member('Downson', 'Dline', 'DN1', 'AD1', RoleID: 8);

        $this->activate($downline, 'AD1');

        $this->assertSame(0, $this->eligible()->count());
    }

    public function test_self_referral_never_qualifies(): void
    {
        $member = $this->member('Selfson', 'Self', 'SE1', RoleID: 8);

        $this->activate($member, 'SE1');

        $this->assertSame(0, $this->eligible()->count());
    }

    public function test_activations_outside_the_window_do_not_qualify(): void
    {
        $upline = $this->member('Uplineson', 'Uline', 'UP1', RoleID: 7);
        $downline = $this->member('Downson', 'Dline', 'DN1', 'UP1', RoleID: 8);

        // One day before the window opens (the window starts on the 19th).
        $this->activate($downline, 'UP1', at: '2026-08-18 23:59:59');

        $this->assertSame(0, $this->eligible()->count());
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * The window's eligible members, keyed by UserID for easy assertions.
     */
    private function eligible()
    {
        return $this->service->eligibleMembers(
            Carbon::parse(self::START),
            Carbon::parse(self::END)
        )->keyBy(fn ($row) => $row['user']->UserID);
    }

    private function member(
        string $lastname,
        string $firstname,
        string $code,
        ?string $upline = null,
        int $RoleID = 8
    ): User {
        return User::create([
            'username' => strtolower($firstname.'_'.$code),
            'password' => bcrypt('password'),
            'lastname' => $lastname,
            'firstname' => $firstname,
            'RoleID' => $RoleID,
            'referralCode' => $code,
            'uplineCode' => $upline,
            'email' => strtolower($code).'@test.local',
        ]);
    }

    /**
     * Approve an activation and write its Pangkabuhayan share, the same way
     * the activation review flow does — that Completed FEE004 row is what
     * both the pool and the wheel are built from.
     */
    private function activate(User $member, string $uplineCode, string $at = '2026-08-20 10:00:00'): Activation
    {
        $activation = Activation::create([
            'UserID' => $member->UserID,
            'amount' => 1250.00,
            'type' => 'W',
            'payment_method' => 'Cash',
            'upline_code' => $uplineCode,
            'status' => 'Approved',
        ])->forceFill(['created_at' => $at, 'updated_at' => $at]);
        $activation->save();

        (new Ledger([
            'RefID' => SpinWheelService::PANGKABUHAYAN_FEE_ID,
            'amount' => 50.00,
            'Source' => 'MF',
            'ActivationID' => $activation->ActivationID,
            'status' => 'Completed',
        ]))->forceFill(['created_at' => $at, 'updated_at' => $at])->save();

        return $activation;
    }
}
