<?php

namespace App\Services;

use App\Models\Disbursement;
use App\Models\Ledger;
use App\Models\MembershipFee;
use App\Models\Setting;
use App\Models\SpinDraw;
use App\Models\SpinPrize;
use App\Models\SpinWinner;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Spin the Wheel — the monthly Pangkabuhayan raffle.
 *
 * Rules implemented here:
 *  - A cycle is drawn on the configured draw day (the `spin_draw_day`
 *    setting, 1–28, editable before a cycle's first spin) and covers the
 *    window from that day of the previous month up to the day before the
 *    draw (e.g. the September 19 draw covers August 19 – September 18).
 *  - The prize pool is the Pangkabuhayan membership-fee collection inside
 *    that window.
 *  - Number of winners = floor(pool ÷ prize amount), e.g. ₱11,350 ÷ ₱275 = 41.
 *  - Only members with RoleID 5, 6, 7 or 8 qualify, and only when they
 *    actually invited at least one downline whose Pangkabuhayan share was
 *    collected inside the window — the same rows that fund the pool, so the
 *    prizes are always backed by that cycle's income.
 *  - A member leaves the wheel as soon as they win, so nobody can take two
 *    prizes from the same cycle.
 *  - Winners are not emailed. The board's winners table and the news feed
 *    announcement are the only announcement.
 *  - Every winner is booked as an expense in `ledgers`: Source 'PK', the
 *    member's UserID as RefID, a negative amount and DrawID pointing at the
 *    cycle. The row is 'Pending' until an administrator tags the prize as
 *    claimed, and only then does it count against the books.
 */
class SpinWheelService
{
    /** Day of the month a cycle is drawn — the `spin_draw_day` setting. */
    public const DRAW_DAY_SETTING = 'spin_draw_day';

    /** Draw day used when the setting is missing or out of range (1–28). */
    public const DEFAULT_DRAW_DAY = 19;

    /** Settings toggle that turns the whole board on and off. */
    public const ACTIVE_SETTING = 'activate_spin_pangkabuhayan';

    /**
     * Whether the board is enabled. A missing or empty setting counts as on,
     * so an install that never wrote the row still has a working wheel.
     */
    public static function isActive(): bool
    {
        $value = Setting::where('name', self::ACTIVE_SETTING)->value('value');

        if ($value === null || trim((string) $value) === '') {
            return true;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Fallback membership-fee code for the Pangkabuhayan share. The lookup
     * prefers the fee actually named "Pangkabuhayan" (see
     * pangkabuhayanFeeId()) because the codes are business data.
     */
    public const PANGKABUHAYAN_FEE_ID = 'FEE005';

    /**
     * The membership fee that funds the wheel and absorbs its prize payouts.
     * Resolved by name so an install with different fee codes still works.
     */
    public function pangkabuhayanFeeId(): string
    {
        $feeId = MembershipFee::query()
            ->whereRaw('LOWER(TRIM(COALESCE(FeeName, \'\'))) = ?', ['pangkabuhayan'])
            ->value('FeeID');

        return filled($feeId) ? (string) $feeId : self::PANGKABUHAYAN_FEE_ID;
    }

    public const CLAIM_INSTRUCTIONS_SETTING = 'spin_claim_instructions';

    public const DEFAULT_CLAIM_INSTRUCTIONS = 'Present a valid government-issued ID at our office to claim your prize, or contact us to arrange pickup. Prizes are released to the winning member only.';

    /** Ledger Source used for a spin prize expense. */
    public const PRIZE_LEDGER_SOURCE = 'PK';

    /**
     * The only roles that may appear on the wheel: Branch Managers (5, 6, 7)
     * and Satellite members (8). Everyone else — administrators, agency and
     * plain member accounts — never gets a segment.
     */
    public const ELIGIBLE_ROLE_IDS = [5, 6, 7, 8];

    /*     * How many past cycles the modal offers in its month selector. */
    public const RECENT_CYCLES = 6;

    /*
    |--------------------------------------------------------------------------
    | Configuration (stored as settings, editable from the modal)
    |--------------------------------------------------------------------------
    */

    /**
     * The day of the month a cycle is drawn, 1–28: the `spin_draw_day`
     * setting, editable before a cycle's first spin. Days above 28 are
     * never accepted because short months would push the draw into the
     * next one.
     */
    public function drawDay(): int
    {
        $value = Setting::where('name', self::DRAW_DAY_SETTING)->value('value');

        return is_numeric($value) && (int) $value >= 1 && (int) $value <= 28
            ? (int) $value
            : self::DEFAULT_DRAW_DAY;
    }

    public function saveDrawDay(int $day): void
    {
        if ($day < 1 || $day > 28) {
            throw new InvalidArgumentException('The draw day must be between 1 and 28.');
        }

        Setting::updateOrCreate(
            ['name' => self::DRAW_DAY_SETTING],
            ['value' => (string) $day]
        );
    }

    /**
     * One-line schedule description for the admin UI, e.g. "The wheel is
     * drawn every 19th — cycles cover the 19th of the previous month to
     * the 18th." Out-of-range days are clamped to 1–28.
     */
    public static function describeSchedule(int $day): string
    {
        $day = max(1, min(28, $day));

        if ($day === 1) {
            return 'The wheel is drawn every 1st — cycles cover the whole previous month.';
        }

        return 'The wheel is drawn every '.self::ordinal($day)
            .' — cycles cover the '.self::ordinal($day).' of the previous month to the '
            .self::ordinal($day - 1).'.';
    }

    /** 1st, 2nd, 3rd, 4th … 11th/12th/13th, 21st … */
    public static function ordinal(int $number): string
    {
        $suffix = in_array($number % 100, [11, 12, 13], true)
            ? 'th'
            : match ($number % 10) {
                1 => 'st',
                2 => 'nd',
                3 => 'rd',
                default => 'th',
            };

        return $number.$suffix;
    }

    /*
    |--------------------------------------------------------------------------
    | Prize stock (spin_prizes)
    |--------------------------------------------------------------------------
    */

    /** The whole prize catalogue, ordered the way it is administered. */
    public function prizes(): Collection
    {
        return SpinPrize::orderBy('category')->orderBy('name')->get();
    }

    /** Prizes that can still be won: active and with stock left. */
    public function availablePrizes(): Collection
    {
        return SpinPrize::query()
            ->where('status', 'Active')
            ->where('qty', '>', 0)
            ->orderBy('category')
            ->orderBy('name')
            ->get();
    }

    /**
     * Units left on the shelf. This is the number of spins the wheel still
     * has to make for the prize table — one unit per winner.
     */
    public function prizeStock(): int
    {
        return (int) SpinPrize::query()
            ->where('status', 'Active')
            ->where('qty', '>', 0)
            ->sum('qty');
    }

    /** Money value of the stock still on the shelf. */
    public function prizeStockValue(): float
    {
        return round((float) SpinPrize::query()
            ->where('status', 'Active')
            ->where('qty', '>', 0)
            ->sum(DB::raw('qty * price_per_unit')), 2);
    }

    /**
     * "How to claim" text printed in the news feed announcement.
     */
    public function claimInstructions(): string
    {
        $value = Setting::where('name', self::CLAIM_INSTRUCTIONS_SETTING)->value('value');

        return filled($value)
            ? (string) $value
            : self::DEFAULT_CLAIM_INSTRUCTIONS;
    }

    public function saveClaimInstructions(string $instructions): void
    {
        Setting::updateOrCreate(
            ['name' => self::CLAIM_INSTRUCTIONS_SETTING],
            ['value' => trim($instructions) !== ''
                ? trim($instructions)
                : self::DEFAULT_CLAIM_INSTRUCTIONS]
        );
    }

    /**
     * Company details offered to members who ask how to claim.
     *
     * @return array{name: string, contact: string, email: string}
     */
    public function company(): array
    {
        $value = fn (string $key) => (string) (Setting::where('name', $key)->value('value') ?? '');

        return [
            'name' => $value('company_name') ?: 'TRIFECTA',
            'contact' => $value('company_contact'),
            'email' => $value('company_email'),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Cycle dates
    |--------------------------------------------------------------------------
    */

    /**
     * The draw date currently in force: the latest occurrence of the
     * configured draw day that has already happened. A cycle stays in
     * force until the next draw day arrives.
     */
    public function activeDrawDate(?CarbonInterface $now = null): CarbonInterface
    {
        $now = $now ? $now->copy() : Carbon::now();
        $day = $this->drawDay();

        return $now->day >= $day
            ? $now->copy()->day($day)->startOfDay()
            : $now->copy()->subMonthNoOverflow()->day($day)->startOfDay();
    }

    /**
     * The next draw date, i.e. the cycle that has not opened yet.
     */
    public function nextDrawDate(?CarbonInterface $now = null): CarbonInterface
    {
        return $this->activeDrawDate($now)->copy()->addMonthNoOverflow();
    }

    /**
     * Collection window for a draw date: the configured draw day of the
     * previous month 00:00:00 through the day before the draw 23:59:59.
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    public function periodFor(CarbonInterface $drawDate): array
    {
        $start = $drawDate->copy()->subMonthNoOverflow()->startOfDay();
        $end = $drawDate->copy()->subDay()->endOfDay();

        return [$start, $end];
    }

    /**
     * Selectable cycles, newest first (defaults to the active cycle).
     *
     * @return array<int, CarbonInterface>
     */
    public function recentDrawDates(?CarbonInterface $now = null, int $count = self::RECENT_CYCLES): array
    {
        $dates = [];
        $drawDate = $this->activeDrawDate($now);

        for ($i = 0; $i < $count; $i++) {
            $dates[] = $drawDate->copy()->subMonthsNoOverflow($i);
        }

        return $dates;
    }

    /**
     * Recent cycles whose coverage window actually collected Pangkabuhayan,
     * newest first — the cycles shown in the fund report table and offered in
     * the wheel's cycle picker. Cycles with an empty pool are hidden from both.
     *
     * For cycles that already have a draw row the stored snapshot is used, so
     * the amounts agree with the fund report table; otherwise the window's
     * collection is computed from the ledgers.
     *
     * @return Collection<int, array{date: CarbonInterface, start: CarbonInterface, end: CarbonInterface, collected: float, draw: ?SpinDraw}>
     */
    public function collectedCycles(?CarbonInterface $now = null, int $count = self::RECENT_CYCLES): Collection
    {
        return collect($this->recentDrawDates($now, $count))
            ->map(function (CarbonInterface $date) {
                [$start, $end] = $this->periodFor($date);

                $draw = SpinDraw::where('draw_date', $date->toDateString())->first();

                return [
                    'date' => $date->copy(),
                    'start' => $start,
                    'end' => $end,
                    'collected' => $draw
                        ? round((float) $draw->pangkabuhayan_total, 2)
                        : round($this->pangkabuhayanTotal($start, $end), 2),
                    'draw' => $draw,
                ];
            })
            ->filter(fn (array $cycle) => $cycle['collected'] > 0)
            ->values();
    }

    /*
    |--------------------------------------------------------------------------
    | Pangkabuhayan pool + the members it elects
    |--------------------------------------------------------------------------
    */

    /**
     * The Pangkabuhayan share collected inside a window.
     */
    public function pangkabuhayanTotal(CarbonInterface $start, CarbonInterface $end): float
    {
        return (float) DB::table('ledgers')
            ->where('Source', 'MF')
            ->where('RefID', $this->pangkabuhayanFeeId())
            ->where('status', 'Completed')
            ->whereBetween('created_at', [$start, $end])
            ->sum('amount');
    }

    /**
     * Members who qualified inside the window, in wheel order.
     *
     * A wheel spot is earned by inviting: the member must hold RoleID 5, 6, 7
     * or 8 and have at least one downline whose Pangkabuhayan share was
     * collected inside the window. The activated downlines themselves do not
     * get a spot — only the upline who invited them does.
     *
     * Each entry is ['user' => User, 'invites' => int] where invites counts
     * the member's qualifying invitations in the window. Self-referrals never
     * count.
     *
     * @return Collection<int, array{user: User, invites: int}>
     */
    public function eligibleMembers(
        CarbonInterface $start,
        CarbonInterface $end
    ): Collection {
        // Uplines of the collected activations who hold an eligible role.
        $credits = [];

        $rows = DB::table('ledgers as l')
            ->join('activations as a', 'a.ActivationID', '=', 'l.ActivationID')
            ->join('users as u', 'u.referralCode', '=', 'a.upline_code')
            ->where('l.Source', 'MF')
            ->where('l.RefID', $this->pangkabuhayanFeeId())
            ->where('l.status', 'Completed')
            ->whereBetween('l.created_at', [$start, $end])
            ->whereColumn('a.UserID', '!=', 'u.UserID') // ignore self-referrals
            ->whereIn('u.RoleID', self::ELIGIBLE_ROLE_IDS)
            ->selectRaw('u.UserID as uid, COUNT(*) as credits')
            ->groupBy('u.UserID')
            ->get();

        foreach ($rows as $row) {
            $invites = (int) $row->credits;

            // At least one invite is required — a spot is never free.
            if ($invites >= 1) {
                $credits[(int) $row->uid] = $invites;
            }
        }

        if ($credits === []) {
            return collect();
        }

        $users = User::whereIn('UserID', array_keys($credits))
            ->get()
            ->keyBy('UserID');

        return collect($credits)
            ->map(fn (int $count, int $uid) => $users->has($uid)
                ? ['user' => $users->get($uid), 'invites' => $count]
                : null)
            ->filter()
            ->sortBy(fn ($row) => mb_strtoupper(
                trim(($row['user']->lastname ?? '').' '.($row['user']->firstname ?? ''))
            ))
            ->values();
    }

    /**
     * How many winners a cycle hands out — the number the administrator set
     * on the draw itself (`spin_draws.winners_count`).
     */
    public function drawTarget(SpinDraw $draw): int
    {
        return max(0, (int) $draw->winners_count);
    }

    /**
     * Store the cycle's setup: the draw date (which fixes the Pangkabuhayan
     * window), how many winners it gives away and its budget total.
     *
     * Only allowed before the first spin — once a prize is out the door the
     * cycle's shape is history.
     */
    public function saveDrawSetup(
        SpinDraw $draw,
        CarbonInterface $drawDate,
        int $winners,
        float $budgetTotal
    ): SpinDraw {
        if (SpinWinner::where('DrawID', $draw->DrawID)->exists()) {
            throw new RuntimeException(
                'The draw setup can no longer be changed once the cycle has started spinning.'
            );
        }

        $drawDate = $drawDate->copy()->startOfDay();

        $conflict = SpinDraw::query()
            ->where('draw_date', $drawDate->toDateString())
            ->whereKeyNot($draw->DrawID)
            ->first();

        if ($conflict) {
            throw new RuntimeException(
                'A draw already exists on '.$drawDate->format('M j, Y').'. Pick another date.'
            );
        }

        [$start, $end] = $this->periodFor($drawDate);

        $draw->forceFill([
            'draw_date' => $drawDate->toDateString(),
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'winners_count' => max(1, $winners),
            'pangkabuhayan_total' => max(0, round($budgetTotal, 2)),
            'status' => 'Pending',
        ])->save();

        return $draw;
    }

    /*
    |--------------------------------------------------------------------------
    | Draw records
    |--------------------------------------------------------------------------
    */

    /**
     * Get (or create) the draw row for a cycle. The prizes live in
     * `spin_prizes`, so a draw only snapshots the Pangkabuhayan window it
     * covers — what is given away comes from the shelf at spin time.
     */
    public function ensureDraw(CarbonInterface $drawDate, bool $refreshSnapshot = true): SpinDraw
    {
        $drawDate = $drawDate->copy()->startOfDay();
        [$start, $end] = $this->periodFor($drawDate);

        $draw = SpinDraw::firstOrNew(['draw_date' => $drawDate->toDateString()]);

        if (! $draw->exists) {
            $draw->fill([
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'pangkabuhayan_total' => $this->pangkabuhayanTotal($start, $end),
                'status' => 'Pending',
            ])->save();

            return $draw;
        }

        $hasWinners = SpinWinner::where('DrawID', $draw->DrawID)->exists();

        if ($refreshSnapshot && ! $hasWinners) {
            // The window follows the draw date, but the budget total is set by
            // the administrator — never overwrite it with the window's
            // collections while a cycle is still open.
            $draw->forceFill([
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
            ])->save();
        }

        return $draw;
    }

    /**
     * Members still on the wheel for a cycle. Anyone who has already won in
     * this cycle is removed, so a member can only ever take one prize from a
     * draw.
     *
     * @return Collection<int, array{user: User, invites: int}>
     */
    public function wheelMembers(SpinDraw $draw): Collection
    {
        [$start, $end] = $this->periodFor($draw->draw_date->copy());

        $wonIds = SpinWinner::where('DrawID', $draw->DrawID)->pluck('UserID');

        return $this->eligibleMembers($start, $end)
            ->reject(fn ($row) => $wonIds->contains($row['user']->UserID))
            ->values();
    }

    /**
     * Winners already drawn for a cycle, oldest spin first. Each winner gets
     * their prize-expense ledger row attached (relation 'ledger'), paired
     * from the draw's Source PK rows — see prizeLedgersByMember().
     */
    public function winnersOf(SpinDraw $draw): Collection
    {
        $winners = SpinWinner::with('user')
            ->where('DrawID', $draw->DrawID)
            ->orderBy('WinnerID')
            ->get();

        $ledgers = $this->prizeLedgersByMember($draw);

        foreach ($winners as $winner) {
            $winner->setRelation('ledger', $this->prizeLedgerFor($ledgers, $winner));
        }

        return $winners;
    }

    /**
     * Winner slots still available: the number of winners the cycle planned
     * that have not been drawn yet, capped by the members still on the wheel
     * (a member wins once a cycle) and by the prize units on the shelf.
     */
    public function remainingSlots(SpinDraw $draw): int
    {
        $drawn = SpinWinner::where('DrawID', $draw->DrawID)->count();
        $planned = max(0, $this->drawTarget($draw) - $drawn);

        return max(0, min($planned, $this->prizeStock(), $this->wheelMembers($draw)->count()));
    }

    /*
    |--------------------------------------------------------------------------
    | Spinning
    |--------------------------------------------------------------------------
    */

    /**
     * Draw one winner for a cycle.
     *
     * The winner is picked with a uniform (cryptographically random) draw on
     * the server; the returned index tells the browser which wheel segment the
     * animation must land on.
     *
     * @return array{index: int, total: int, winner: array<string, mixed>}
     */
    public function spin(SpinDraw $draw, ?int $drawnBy = null): array
    {
        return DB::transaction(function () use ($draw, $drawnBy) {
            $draw = SpinDraw::whereKey($draw->DrawID)->lockForUpdate()->firstOrFail();

            if ($this->remainingSlots($draw) <= 0) {
                throw new RuntimeException('This cycle already has all of its winners.');
            }

            $pool = $this->wheelMembers($draw);

            if ($pool->isEmpty()) {
                throw new RuntimeException('There are no eligible members left on the wheel.');
            }

            // Prizes still on the shelf, locked for this draw. Every unit is a
            // slot in the bag, so a prize with more stock is more likely to
            // come out — exactly like a real raffle drum.
            $prizes = $this->availablePrizes();

            if ($prizes->isEmpty()) {
                throw new RuntimeException('There are no prizes left to give away. Add stock under Spin the Wheel prizes.');
            }

            $pick = random_int(0, max(0, (int) $prizes->sum('qty') - 1));
            $prize = $prizes->first();

            foreach ($prizes as $candidate) {
                if ($pick < (int) $candidate->qty) {
                    $prize = $candidate;
                    break;
                }

                $pick -= (int) $candidate->qty;
            }

            $index = random_int(0, $pool->count() - 1);
            $picked = $pool[$index];

            // `winners_count` is the cycle's planned number, so count the
            // drawn rows separately instead of aliasing the relation onto it.
            $drawnBefore = SpinWinner::where('DrawID', $draw->DrawID)->count();

            $winner = SpinWinner::create([
                'DrawID' => $draw->DrawID,
                'UserID' => $picked['user']->UserID,
                'prize_name' => $prize->name,
                'prize_unit' => $prize->unit,
                'prize_amount' => $prize->price_per_unit,
                'prize_qty' => 1,
                'DrawnBy' => $drawnBy,
                'status' => 'Unclaimed',
            ]);

            // One unit left the shelf for this winner.
            $prize->decrement('qty');

            // Book the prize as a Pangkabuhayan expense straight away, so the
            // cost of the draw is on the books from the moment it is drawn.
            $this->bookPrize($draw, $winner);

            if ($this->remainingSlots($draw->fresh()) <= 0) {
                $draw->forceFill(['status' => 'Completed'])->save();
            }

            return [
                'index' => $index,
                'total' => $pool->count(),
                'winner' => [
                    'WinnerID' => $winner->WinnerID,
                    'UserID' => $picked['user']->UserID,
                    'name' => $this->displayName($picked['user']),
                    'invites' => $picked['invites'],
                    'prize_name' => (string) $winner->prize_name,
                    'prize_unit' => (string) $winner->prize_unit,
                    'prize_amount' => (float) $winner->prize_amount,
                    'prize_qty' => (int) $winner->prize_qty,
                    'spin_order' => $drawnBefore + 1,
                ],
            ];
        });
    }

    /**
     * Book one prize as a Pangkabuhayan expense in the ledger.
     *
     * Source 'PK', RefID = the member's UserID, a negative amount (money going
     * out) and DrawID pointing at the cycle — the ledger row is linked to the
     * draw the same way an activation payment is linked through ActivationID.
     * ActivationID and WithdrawID are left NULL — a prize belongs to neither.
     * The row starts as 'Pending' and is only counted against the books once
     * an admin tags the prize claimed.
     *
     * The winner row is not modified: which expense belongs to which winner is
     * derived from per-member win order (see prizeLedgersByMember()).
     */
    private function bookPrize(SpinDraw $draw, SpinWinner $winner): Ledger
    {
        $ledger = Ledger::create([
            'RefID' => (string) $winner->UserID,
            'amount' => -abs((float) $winner->prize_amount),
            'Source' => self::PRIZE_LEDGER_SOURCE,
            'DrawID' => $draw->DrawID,
            'ActivationID' => null,
            'status' => 'Pending',
        ]);

        // The prize is also a real payout, so it is recorded in the
        // Disbursement tab against the Pangkabuhayan fund.
        $this->bookPrizeDisbursement($draw, $winner);

        return $ledger;
    }

    /**
     * Record the prize as a Pangkabuhayan disbursement (Unposted), linked to
     * the winner. It deducts from the Pangkabuhayan fund on the Disbursement
     * tab and becomes Posted when the prize is tagged as claimed.
     */
    private function bookPrizeDisbursement(SpinDraw $draw, SpinWinner $winner): Disbursement
    {
        $member = $winner->user ?: User::find($winner->UserID);

        return Disbursement::firstOrCreate(
            ['WinnerID' => $winner->WinnerID],
            [
                'FeeID' => $this->pangkabuhayanFeeId(),
                'amount' => round(abs((float) $winner->prize_amount), 2),
                'remarks' => 'Spin the Wheel — '.$winner->prize_name
                    .' ('.max(1, (int) $winner->prize_qty).' '.($winner->prize_unit ?: 'unit').')'
                    .' for '.$this->displayName($member)
                    .' · draw '.$draw->draw_date->format('M j, Y'),
                'CreatedBy' => $winner->DrawnBy,
                'status' => 0,
            ]
        );
    }

    /**
     * Undo the most recent spin of a cycle (an admin safety valve for a
     * mis-click). Re-opens the cycle if it had been completed, and removes the
     * Pangkabuhayan expense that spin booked.
     *
     * A prize that has already been tagged as claimed is refused: that rice is
     * physically out of the door, so quietly deleting its expense would leave
     * the books wrong.
     *
     * @throws RuntimeException when the last winner's prize was already claimed
     */
    public function undoLastWinner(SpinDraw $draw): bool
    {
        return (bool) DB::transaction(function () use ($draw) {
            $last = SpinWinner::where('DrawID', $draw->DrawID)
                ->orderByDesc('WinnerID')
                ->lockForUpdate()
                ->first();

            if (! $last) {
                return false;
            }

            if ((string) $last->status === 'Claimed') {
                throw new RuntimeException(
                    'That prize is already tagged as claimed, so the spin can no longer be undone. '
                    .'Set the winner back to Unclaimed first if this was a mistake.'
                );
            }

            $ledger = $this->prizeLedgerFor(
                $this->prizeLedgersByMember($draw, true),
                $last
            );

            $ledger?->delete();

            // Withdraw the still-unposted Pangkabuhayan payout.
            Disbursement::where('WinnerID', $last->WinnerID)
                ->where('status', 0)
                ->delete();

            // Put the unit back on the shelf.
            $prize = SpinPrize::where('name', $last->prize_name)->first();
            $prize?->increment('qty', max(1, (int) $last->prize_qty));

            $last->delete();

            $draw->forceFill(['status' => 'Pending'])->save();

            return true;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Claiming prizes
    |--------------------------------------------------------------------------
    */

    /**
     * Tag a prize as claimed: its Pangkabuhayan expense moves from Pending to
     * Completed, which is when it starts counting against the books.
     *
     * @return array{ok: bool, message: string}
     */
    public function markClaimed(SpinDraw $draw, int $winnerID): array
    {
        return DB::transaction(function () use ($draw, $winnerID) {
            $winner = SpinWinner::where('DrawID', $draw->DrawID)
                ->where('WinnerID', $winnerID)
                ->with('user')
                ->lockForUpdate()
                ->first();

            if (! $winner) {
                return [
                    'ok' => false,
                    'message' => 'That winner does not belong to this cycle.',
                ];
            }

            if ((string) $winner->status === 'Claimed') {
                return [
                    'ok' => false,
                    'message' => $this->displayName($winner->user).' was already tagged as claimed.',
                ];
            }

            $winner->forceFill(['status' => 'Claimed'])->save();

            $ledger = $this->ledgerForWinner($draw, $winner);
            $ledger->forceFill(['status' => 'Completed'])->save();

            // Post the Pangkabuhayan payout on the Disbursement tab.
            Disbursement::where('WinnerID', $winner->WinnerID)
                ->update(['status' => 1, 'updated_at' => now()]);

            return [
                'ok' => true,
                'message' => 'Prize released to '.$this->displayName($winner->user)
                    .'. The ₱'.number_format(abs((float) $ledger->amount), 2)
                    .' Pangkabuhayan expense (ledger #'.$ledger->TransactionID.') is now Completed.',
            ];
        });
    }

    /**
     * Tag every still-pending prize of a cycle as claimed.
     *
     * @return array{ok: bool, claimed: int, message: string}
     */
    public function markAllClaimed(SpinDraw $draw): array
    {
        $claimed = 0;

        foreach (SpinWinner::where('DrawID', $draw->DrawID)->pluck('WinnerID') as $winnerID) {
            if ($this->markClaimed($draw, (int) $winnerID)['ok']) {
                $claimed++;
            }
        }

        return [
            'ok' => $claimed > 0,
            'claimed' => $claimed,
            'message' => $claimed > 0
                ? $claimed.' prize(s) tagged as claimed. Their Pangkabuhayan expenses are now Completed.'
                : 'There were no pending prizes to tag for this cycle.',
        ];
    }

    /**
     * The draw's prize-expense rows (Source 'PK', DrawID = this cycle), grouped
     * by the winning member's UserID (RefID) in booking order.
     *
     * The link between a winner and their expense runs entirely through the
     * ledger row itself — DrawID + RefID, mirroring how an activation payment
     * is linked through ActivationID. A member can win more than once per
     * cycle, so their Nth win pairs with their Nth PK row (TransactionID order
     * within their RefID group): rows are written one per spin, strictly in
     * spin order, inside the same transaction.
     *
     * @return Collection<int, Collection<int, Ledger>>
     */
    private function prizeLedgersByMember(SpinDraw $draw, bool $lock = false): Collection
    {
        $query = Ledger::where('DrawID', $draw->DrawID)
            ->where('Source', self::PRIZE_LEDGER_SOURCE)
            ->orderBy('TransactionID');

        return ($lock ? $query->lockForUpdate() : $query)
            ->get()
            ->groupBy(fn (Ledger $ledger) => (int) $ledger->RefID);
    }

    /**
     * The expense row that belongs to a winner: the Nth 'PK' row of their
     * UserID within the draw, where N is how many times that member has won
     * this cycle (see memberWinIndex()). Null when none was booked yet — a
     * winner drawn before the ledger integration, or whose row was deleted by
     * hand; callers book one on the spot in that case.
     */
    private function prizeLedgerFor(Collection $ledgersByMember, SpinWinner $winner): ?Ledger
    {
        return $ledgersByMember
            ->get((int) $winner->UserID)
            ?->get($this->memberWinIndex($winner));
    }

    /**
     * The 0-based index of a winner within their own wins of the cycle: how
     * many times the same member had already won before this spin. This is
     * deliberately NOT the global spin_order — that counts every spin of the
     * cycle, so member B winning spin #2 is still on their FIRST prize.
     */
    private function memberWinIndex(SpinWinner $winner): int
    {
        return SpinWinner::query()
            ->where('DrawID', $winner->DrawID)
            ->where('UserID', $winner->UserID)
            ->where('WinnerID', '<', $winner->WinnerID)
            ->count();
    }

    /**
     * The expense row for a winner, booked on the spot when it is missing —
     * e.g. for winners drawn before the ledger integration, or whose expense
     * row was deleted by hand.
     */
    private function ledgerForWinner(SpinDraw $draw, SpinWinner $winner): Ledger
    {
        $ledger = $this->prizeLedgerFor(
            $this->prizeLedgersByMember($draw, true),
            $winner
        );

        return $ledger ?: $this->bookPrize($draw, $winner);
    }

    /**
     * How many prizes of a cycle are claimed and how many are still pending.
     *
     * Anything drawn but not tagged as claimed counts as pending, including a
     * winner drawn before the ledger integration whose expense row has not been
     * booked yet — their row is written the moment they are tagged.
     *
     * @return array{claimed: int, pending: int}
     */
    private function claimCounts(SpinDraw $draw): array
    {
        $drawn = SpinWinner::where('DrawID', $draw->DrawID)->count();

        $claimed = SpinWinner::where('DrawID', $draw->DrawID)
            ->where('status', 'Claimed')
            ->count();

        return [
            'claimed' => $claimed,
            'pending' => max(0, $drawn - $claimed),
        ];
    }

    /**
     * Everything the modal needs to describe a cycle.
     */
    public function summary(SpinDraw $draw): array
    {
        $draw->refresh();

        $drawn = SpinWinner::where('DrawID', $draw->DrawID)->count();
        $eligible = $this->eligibleMembers(
            $draw->period_start->copy()->startOfDay(),
            $draw->period_end->copy()->endOfDay()
        );

        $claim = $this->claimCounts($draw);

        $next = $this->nextDrawDate();

        $claimedAmount = round((float) SpinWinner::where('DrawID', $draw->DrawID)
            ->where('status', 'Claimed')
            ->sum('prize_amount'), 2);

        $pendingAmount = round((float) SpinWinner::where('DrawID', $draw->DrawID)
            ->where('status', '!=', 'Claimed')
            ->sum('prize_amount'), 2);

        return [
            'draw_date' => $draw->draw_date->copy(),
            'period_start' => $draw->period_start->copy(),
            'period_end' => $draw->period_end->copy(),
            'pangkabuhayan_total' => (float) $draw->pangkabuhayan_total,
            'prize_stock' => $this->prizeStock(),
            'prize_stock_value' => $this->prizeStockValue(),
            'prizes' => $this->availablePrizes()->map(fn (SpinPrize $prize) => [
                'id' => (int) $prize->SpinPrizeID,
                'name' => (string) $prize->name,
                'category' => (string) $prize->category,
                'unit' => (string) $prize->unit,
                'price' => (float) $prize->price_per_unit,
                'qty' => (int) $prize->qty,
            ])->values()->all(),
            'winners_target' => $this->drawTarget($draw),
            'winners_count' => $drawn,
            'winners_planned' => $this->drawTarget($draw),
            'claimed_count' => $claim['claimed'],
            'pending_count' => $claim['pending'],
            'claim_costs' => [
                'claimed' => $claimedAmount,
                'pending' => $pendingAmount,
            ],
            'remaining_slots' => $this->remainingSlots($draw),
            'eligible_count' => $eligible->count(),
            'status' => (string) $draw->status,
            'next_draw_date' => $next->copy(),
            'next_period' => $this->periodFor($next),
            'has_winners' => $drawn > 0,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Fund report + the full winners list
    |--------------------------------------------------------------------------
    */

    /**
     * Where the Pangkabuhayan money went, per cycle: what was collected in the
     * window, what has been booked as prize expenses and how much of that is
     * already claimed (Released) vs still pending — the fund balance is what
     * has not been promised as rice yet. Derived entirely from ledgers +
     * spin_draws, so nothing new is stored.
     *
     * Only cycles that actually collected Pangkabuhayan in their window are
     * listed — empty cycles carry no fund movement.
     *
     * @return array{rows: Collection, unrecorded: Collection, totals: array{collected: float, booked: float, claimed: float, pending: float, balance: float}}
     */
    public function fundReport(): array
    {
        $draws = SpinDraw::query()
            ->orderByDesc('draw_date')
            ->get();

        $rows = $draws->map(function (SpinDraw $draw) {
            $expenses = Ledger::where('DrawID', $draw->DrawID)
                ->where('Source', self::PRIZE_LEDGER_SOURCE)
                ->get(['status', 'amount']);

            $claimed = round((float) $expenses
                ->where('status', 'Completed')->sum('amount'), 2);
            $pending = round((float) $expenses
                ->where('status', '!=', 'Completed')->sum('amount'), 2);

            $collected = round((float) $draw->pangkabuhayan_total, 2);

            $prizes = SpinWinner::where('DrawID', $draw->DrawID)
                ->selectRaw('prize_name, COUNT(*) as wins, SUM(prize_qty) as units')
                ->groupBy('prize_name')
                ->orderBy('prize_name')
                ->get()
                ->map(fn ($prize) => [
                    'name' => (string) $prize->prize_name,
                    'wins' => (int) $prize->wins,
                    'units' => (int) $prize->units,
                ])
                ->values();

            return [
                'draw_id' => (int) $draw->DrawID,
                'draw_date' => $draw->draw_date->copy(),
                'period_label' => $draw->period_start->copy()->format('M j')
                    .' – '.$draw->period_end->copy()->format('M j, Y'),
                'status' => (string) $draw->status,
                'collected' => $collected,
                'prizes' => $prizes,
                'winners_target' => (int) $draw->winners_count,
                'winners_drawn' => SpinWinner::where('DrawID', $draw->DrawID)->count(),
                'booked' => round(abs($claimed) + abs($pending), 2),
                'claimed' => round(abs($claimed), 2),
                'pending' => round(abs($pending), 2),
                'pending_count' => $expenses->where('status', '!=', 'Completed')->count(),
                'balance' => round($collected - (abs($claimed) + abs($pending)), 2),
            ];
        });

        // Cycles whose window has fully passed but that were never drawn —
        // their Pangkabuhayan collection exists but no prizes were booked.
        $recorded = $draws->pluck('draw_date')->map->toDateString()->all();

        // Empty cycles carry no fund movement, so they are not reported.
        $rows = $rows->filter(fn (array $row) => $row['collected'] > 0)->values();

        $unrecorded = collect($this->recentDrawDates(null, 12))
            ->filter(fn (CarbonInterface $date) => ! in_array($date->toDateString(), $recorded, true))
            ->map(function (CarbonInterface $date) {
                [$start, $end] = $this->periodFor($date);

                return [
                    'draw_date' => $date->copy(),
                    'period_label' => $start->format('M j').' – '.$end->format('M j, Y'),
                    'collected' => round($this->pangkabuhayanTotal($start, $end), 2),
                ];
            })
            ->filter(fn (array $cycle) => $cycle['collected'] > 0)
            ->values();

        $totals = [
            'collected' => round($rows->sum('collected') + $unrecorded->sum('collected'), 2),
            'booked' => round($rows->sum('booked'), 2),
            'claimed' => round($rows->sum('claimed'), 2),
            'pending' => round($rows->sum('pending'), 2),
        ];
        $totals['balance'] = round($totals['collected'] - $totals['booked'], 2);

        return [
            'rows' => $rows,
            'unrecorded' => $unrecorded,
            'totals' => $totals,
        ];
    }

    /**
     * Every winner ever drawn, newest cycle first, each carrying their
     * expense row as the relation 'ledger' (paired the same way the modal
     * pairs them — see prizeLedgersByMember()).
     *
     * @return Collection<int, SpinWinner>
     */
    public function allWinners(): Collection
    {
        $winners = SpinWinner::with(['user', 'draw'])
            ->orderByDesc('DrawID')
            ->orderBy('WinnerID')
            ->get();

        if ($winners->isEmpty()) {
            return $winners;
        }

        $ledgers = Ledger::where('Source', self::PRIZE_LEDGER_SOURCE)
            ->whereIn('DrawID', $winners->pluck('DrawID')->unique())
            ->orderBy('TransactionID')
            ->get()
            ->groupBy(fn (Ledger $ledger) => ((int) $ledger->DrawID).'-'.(int) $ledger->RefID);

        // Nth win of a member in a cycle pairs with their Nth PK row.
        $seen = [];

        foreach ($winners as $winner) {
            $key = ((int) $winner->DrawID).'-'.(int) $winner->UserID;
            $seen[$key] = ($seen[$key] ?? -1) + 1;

            $winner->setRelation('ledger', $ledgers->get($key)?->get($seen[$key]));
        }

        return $winners;
    }

    /*
    |--------------------------------------------------------------------------
    | Presentational helpers
    |--------------------------------------------------------------------------
    */

    public function displayName(?User $user): string
    {
        if (! $user) {
            return 'Unknown Member';
        }

        $name = $this->normalizeSpace(
            ($user->firstname ?? '').' '.($user->lastname ?? '')
        );

        return $name !== '' ? $name : (string) ($user->username ?? 'Member');
    }

    /**
     * Short label used on the wheel segments, e.g. "Juan D.".
     */
    public function shortName(?User $user): string
    {
        if (! $user) {
            return '—';
        }

        $first = $this->normalizeSpace((string) ($user->firstname ?? ''));
        $last = $this->normalizeSpace((string) ($user->lastname ?? ''));

        if ($first === '' && $last === '') {
            return (string) ($user->username ?? 'Member');
        }

        if ($first === '') {
            return $last;
        }

        return $last !== '' ? $first.' '.mb_substr($last, 0, 1).'.' : $first;
    }

    /**
     * First name only — wheel labels have very little room to breathe.
     */
    public function firstName(?User $user): string
    {
        if (! $user) {
            return '—';
        }

        $first = $this->normalizeSpace((string) ($user->firstname ?? ''));

        if ($first !== '') {
            return $first;
        }

        $last = $this->normalizeSpace((string) ($user->lastname ?? ''));

        return $last !== '' ? $last : (string) ($user->username ?? 'Member');
    }

    private function normalizeSpace(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
