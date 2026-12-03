<?php

namespace App\Livewire\Components;

use App\Models\SpinDraw;
use App\Models\SpinWinner;
use App\Models\User;
use App\Services\SpinWheelAnnouncer;
use App\Services\SpinWheelService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Throwable;

/**
 * Pangkabuhayan "Spin the Wheel" board.
 *
 * Rendered as a full page (sidebar → Spin the Wheel), not a modal. Everyone
 * signed in may open the board and follow the draw; only administrators
 * (RoleID 1, 2, 5, 6 or 7) can spin, change the prize or undo a spin.
 *
 * Only RoleID 5–8 members who invited at least one downline in the cycle
 * window appear on the wheel — see SpinWheelService::eligibleMembers().
 */
class SpinWheel extends Component
{
    /** Roles allowed to operate the board. */
    private const ADMIN_ROLES = [1, 2, 5, 6, 7];

    public bool $canSpin = false;

    /** Y-m-d of the cycle currently displayed. */
    public ?string $drawDate = null;

    /** @var array<int, array<string, mixed>> */
    public array $cycles = [];

    /** @var array<string, mixed> */
    public array $summary = [];

    /** @var array<int, array<string, mixed>> */
    public array $wheel = [];

    /** @var array<int, array<string, mixed>> */
    public array $winners = [];

    /** Uplines on the wheel for the displayed cycle. */
    public array $qualified = [];

    /** Name / referral-code filter for the members table. */
    public string $memberSearch = '';

    /** Name / referral-code filter for the winners table. */
    public string $winnerNameFilter = '';

    /** Claim-status filter: all | claimed | pending. */
    public string $winnerStatus = 'all';

    /** Index / size of the wheel the last spin must land on. */
    public ?int $spinIndex = null;

    public ?int $spinTotal = null;

    public ?array $lastWin = null;

    /** Day of the month the wheel is drawn (1–28). */
    public string $drawDay = '19';

    /** Y-m-d being edited in the cycle setup form. */
    public string $drawDateInput = '';

    /** Winners the displayed cycle plans to hand out. */
    public string $winnersCountInput = '10';

    /** Budget total of the displayed cycle. */
    public string $budgetTotalInput = '0';

    /** Y-m-d of a cycle the admin wants to open (create if missing). */
    public string $newDrawDate = '';

    public string $claimInstructions = '';

    public ?string $errorMessage = null;

    // ==========================================
    // LIFECYCLE
    // ==========================================

    public function mount(): void
    {
        $service = $this->service();
        $active = $service->activeDrawDate()->toDateString();
        $dates = collect($this->buildCycles($service))->pluck('date');

        $this->drawDate = $dates->contains($active)
            ? $active
            : (string) ($dates->first() ?? $active);

        $this->newDrawDate = $active;

        $this->load();
    }

    // ==========================================
    // CYCLE SELECTION
    // ==========================================

    public function selectCycle(string $date): void
    {
        // Only cycles the board knows about may be picked.
        $allowed = collect($this->buildCycles($this->service()))->pluck('date');

        if (! $allowed->contains($date)) {
            return;
        }

        $this->drawDate = $date;
        $this->lastWin = null;
        $this->spinIndex = null;
        $this->spinTotal = null;
        $this->errorMessage = null;
        $this->memberSearch = '';
        $this->winnerNameFilter = '';
        $this->winnerStatus = 'all';

        $this->load();
    }

    /**
     * Rebuild the wheel after the animation has finished (so the segments
     * never shift underneath a spin that is still playing).
     */
    public function refreshWheel(): void
    {
        $this->lastWin = null;
        $this->spinIndex = null;
        $this->spinTotal = null;

        $this->load();
    }

    // ==========================================
    // SPIN
    // ==========================================

    public function spin(): void
    {
        $admin = Auth::user();

        if (! $this->userIsAdmin()) {
            $this->errorMessage = 'Only administrators can spin the wheel.';

            return;
        }

        if (! SpinWheelService::isActive()) {
            $this->errorMessage = 'Spin the Wheel is currently turned off in Settings.';

            return;
        }

        $this->errorMessage = null;

        try {
            $result = $this->service()->spin($this->currentDraw(), $admin?->UserID);
        } catch (Throwable $e) {
            Log::warning('Spin the Wheel: spin failed.', [
                'draw_date' => $this->drawDate,
                'admin_id' => $admin?->UserID,
                'error' => $e->getMessage(),
            ]);

            $this->errorMessage = $e->getMessage();
            $this->load();

            return;
        }

        // Refresh this cycle's news feed announcement. It is best effort — the
        // announcer swallows its own failures — so the spin itself is already
        // safely recorded either way. Winners are never emailed.
        $this->announce();

        $this->spinIndex = $result['index'];
        $this->spinTotal = $result['total'];
        $this->lastWin = array_merge($result['winner'], [
            'address' => (string) (User::find($result['winner']['UserID'] ?? null)?->address ?? ''),
        ]);

        // The wheel deliberately is NOT rebuilt here: the browser needs the
        // exact segment list the index refers to until the animation ends.
        $this->dispatch('spin-wheel-result', $result);
    }

    /**
     * Refresh this cycle's announcement post in the dashboard news feed.
     * Winners are never emailed — the board and that post are the only
     * announcement.
     */
    private function announce(): void
    {
        app(SpinWheelAnnouncer::class)->announce($this->currentDraw(), Auth::user());
    }

    /**
     * Called by the browser once the wheel has landed, so the announcement
     * shows up exactly when the pointer stops.
     */
    public function announceWinner(): void
    {
        if (! $this->lastWin) {
            return;
        }

        $text = $this->lastWin['prize_name']
            .' · '.(int) ($this->lastWin['prize_qty'] ?? 1).' '.($this->lastWin['prize_unit'] ?: 'unit')
            .' · ₱'.number_format((float) $this->lastWin['prize_amount'], 2)
            .' · spin #'.$this->lastWin['spin_order'];

        $address = trim((string) ($this->lastWin['address'] ?? ''));

        if ($address !== '') {
            $text .= "\n📍 ".$address;
        }

        $this->dispatch('swal:success', [
            'title' => '🎉 '.$this->lastWin['name'].' wins!',
            'text' => $text,
        ]);
    }

    public function undoLast(): void
    {
        if (! $this->userIsAdmin()) {
            return;
        }

        $this->errorMessage = null;

        $draw = $this->currentDraw();

        try {
            $undone = $this->service()->undoLastWinner($draw);
        } catch (Throwable $e) {
            // e.g. the prize was already tagged as claimed — the expense must
            // not vanish from the books.
            $this->errorMessage = $e->getMessage();
            $this->load();

            return;
        }

        if (! $undone) {
            $this->errorMessage = 'There is no spin to undo for this cycle.';

            return;
        }

        $removedPrize = (float) ($this->lastWin['prize_amount'] ?? $draw->prize_amount);

        // Keep the announcement in step with the wheel.
        app(SpinWheelAnnouncer::class)->announce($draw->fresh(), Auth::user());

        $this->lastWin = null;
        $this->load();

        $this->dispatch('swal:success', [
            'title' => 'Spin removed',
            'text' => 'The most recent winner and their ₱'.number_format($removedPrize, 2)
                .' Pangkabuhayan expense were removed from this cycle, and the announcement was updated.',
        ]);
    }

    // ==========================================
    // CLAIMING (admins)
    // ==========================================

    /**
     * Tag a prize as claimed: its Pangkabuhayan expense ledger row
     * (Source PK) moves from Pending to Completed.
     */
    public function markClaimed(int $winnerID): void
    {
        if (! $this->userIsAdmin()) {
            return;
        }

        $result = $this->service()->markClaimed($this->currentDraw(), $winnerID);

        $this->errorMessage = null;
        $this->load();

        $this->dispatch('swal:success', [
            'title' => $result['ok'] ? '✅ Prize tagged as claimed' : '⚠️ Nothing changed',
            'text' => $result['message'],
        ]);
    }

    /**
     * Tag every still-pending prize of the displayed cycle as claimed.
     */
    public function markAllClaimed(): void
    {
        if (! $this->userIsAdmin()) {
            return;
        }

        $result = $this->service()->markAllClaimed($this->currentDraw());

        $this->errorMessage = null;
        $this->load();

        $this->dispatch('swal:success', [
            'title' => $result['ok'] ? '✅ '.(int) $result['claimed'].' prize(s) claimed' : '⚠️ Nothing to update',
            'text' => $result['message'],
        ]);
    }

    // ==========================================
    // PRIZE / RULES (admins, before the first spin)
    // ==========================================

    /**
     * Save the displayed cycle's setup: draw date, number of winners and the
     * budget total. Only before the first spin of the cycle.
     */
    public function saveDrawSetup(): void
    {
        if (! $this->userIsAdmin()) {
            return;
        }

        if ($this->summary['has_winners'] ?? false) {
            $this->errorMessage = 'The draw setup can no longer be changed once the cycle has started spinning.';

            return;
        }

        $this->validate([
            'drawDateInput' => ['required', 'date'],
            'winnersCountInput' => ['required', 'integer', 'min:1', 'max:1000'],
            'budgetTotalInput' => ['required', 'numeric', 'min:0'],
        ], [
            'drawDateInput.required' => 'Please pick the draw date.',
            'drawDateInput.date' => 'The draw date is not a valid date.',
            'winnersCountInput.required' => 'Please enter how many winners this draw gives away.',
            'winnersCountInput.integer' => 'The number of winners must be a whole number.',
            'winnersCountInput.min' => 'A draw gives away at least one prize.',
            'winnersCountInput.max' => 'That is more winners than a single draw should have (1000 max).',
            'budgetTotalInput.required' => 'Please enter the budget total for this draw.',
            'budgetTotalInput.numeric' => 'The budget total must be a number.',
            'budgetTotalInput.min' => 'The budget total cannot be negative.',
        ]);

        try {
            $draw = $this->service()->saveDrawSetup(
                $this->currentDraw(),
                Carbon::parse($this->drawDateInput),
                (int) $this->winnersCountInput,
                (float) $this->budgetTotalInput
            );
        } catch (Throwable $e) {
            $this->errorMessage = $e->getMessage();
            $this->load();

            return;
        }

        $this->drawDate = $draw->draw_date->toDateString();
        $this->errorMessage = null;
        $this->load();

        $this->dispatch('swal:success', [
            'title' => 'Draw setup saved',
            'text' => $draw->draw_date->format('F j, Y')
                .' · '.(int) $draw->winners_count.' winner(s)'
                .' · budget ₱'.number_format((float) $draw->pangkabuhayan_total, 2)
                .' · covering '.$draw->period_start->format('M j').' – '.$draw->period_end->format('M j, Y').'.',
        ]);
    }

    /** Open the cycle for a date, creating its draw row when it is new. */
    public function openCycle(): void
    {
        if (! $this->userIsAdmin()) {
            return;
        }

        $this->validate([
            'newDrawDate' => ['required', 'date'],
        ], [
            'newDrawDate.required' => 'Please pick the date of the cycle you want to open.',
            'newDrawDate.date' => 'That is not a valid date.',
        ]);

        $draw = $this->service()->ensureDraw(Carbon::parse($this->newDrawDate));

        $this->drawDate = $draw->draw_date->toDateString();
        $this->lastWin = null;
        $this->spinIndex = null;
        $this->spinTotal = null;
        $this->errorMessage = null;
        $this->memberSearch = '';
        $this->winnerNameFilter = '';
        $this->winnerStatus = 'all';

        $this->load();

        $this->dispatch('swal:success', [
            'title' => 'Cycle ready',
            'text' => $draw->draw_date->format('F j, Y').' is open. Set how many winners and the budget total, then spin.',
        ]);
    }

    /** Live schedule description computed from the edited draw day. */
    public function derivedSchedule(): string
    {
        return SpinWheelService::describeSchedule((int) $this->drawDay);
    }

    public function saveDrawDay(): void
    {
        if (! $this->userIsAdmin()) {
            return;
        }

        if ($this->summary['has_winners'] ?? false) {
            $this->errorMessage = 'The draw day can no longer be changed once the cycle has started spinning.';

            return;
        }

        $this->validate([
            'drawDay' => ['required', 'integer', 'min:1', 'max:28'],
        ], [
            'drawDay.required' => 'Please enter the day of the month the wheel is drawn.',
            'drawDay.integer' => 'The draw day must be a whole number.',
            'drawDay.min' => 'The draw day must be between 1 and 28.',
            'drawDay.max' => 'The draw day must be between 1 and 28 — later days would break in short months.',
        ]);

        $this->service()->saveDrawDay((int) $this->drawDay);

        $this->errorMessage = null;
        $this->load();

        $this->dispatch('swal:success', [
            'title' => 'Draw day updated',
            'text' => SpinWheelService::describeSchedule((int) $this->drawDay)
                .' Applies immediately while no winner has been drawn; past draws keep their original windows.',
        ]);
    }

    /**
     * "How to claim" text used in the winner email and the announcement.
     * Editable at any time — it does not affect the draw itself.
     */
    public function saveClaimInstructions(): void
    {
        if (! $this->userIsAdmin()) {
            return;
        }

        $this->validate([
            'claimInstructions' => ['required', 'string', 'max:1000'],
        ], [
            'claimInstructions.required' => 'Please describe how winners can claim their prize.',
            'claimInstructions.max' => 'The claim instructions are too long (1000 characters max).',
        ]);

        $this->service()->saveClaimInstructions($this->claimInstructions);

        $this->errorMessage = null;
        $this->load();

        $this->dispatch('swal:success', [
            'title' => 'Claim instructions saved',
            'text' => 'New winner emails and the announcement will use this text.',
        ]);
    }

    // ==========================================
    // TABLE FILTERS
    // ==========================================

    /** Qualified members after the table's name / referral-code filter. */
    public function filteredQualified(): array
    {
        $search = mb_strtolower(trim($this->memberSearch));

        if ($search === '') {
            return $this->qualified;
        }

        return array_values(array_filter(
            $this->qualified,
            fn (array $member) => str_contains(
                mb_strtolower($member['name'].' '.$member['code']),
                $search
            )
        ));
    }

    /** Winners after the table's name / referral-code + claim-status filters. */
    public function filteredWinners(): array
    {
        $search = mb_strtolower(trim($this->winnerNameFilter));
        $status = $this->winnerStatus;

        return array_values(array_filter(
            $this->winners,
            function (array $winner) use ($search, $status) {
                $claimed = ($winner['claim_status'] ?? 'Pending') === 'Completed';

                if ($status === 'claimed' && ! $claimed) {
                    return false;
                }

                if ($status === 'pending' && $claimed) {
                    return false;
                }

                return $search === '' || str_contains(
                    mb_strtolower($winner['name'].' '.($winner['code'] ?? '')),
                    $search
                );
            }
        ));
    }

    // ==========================================
    // DATA
    // ==========================================

    private function load(): void
    {
        $service = $this->service();

        $draw = $service->ensureDraw(
            $this->drawDate ? Carbon::parse($this->drawDate) : $service->activeDrawDate()
        );

        $this->drawDate = $draw->draw_date->toDateString();

        $summary = $service->summary($draw);

        $this->summary = [
            'draw_label' => $summary['draw_date']->format('F j, Y'),
            'period_label' => $summary['period_start']->format('M j')
                .' – '.$summary['period_end']->format('M j, Y'),
            'pangkabuhayan_total' => $summary['pangkabuhayan_total'],
            'prize_stock' => $summary['prize_stock'],
            'prize_stock_value' => $summary['prize_stock_value'],
            'prizes' => $summary['prizes'],
            'winners_target' => $summary['winners_target'],
            'winners_count' => $summary['winners_count'],
            'remaining_slots' => $summary['remaining_slots'],
            'eligible_count' => $summary['eligible_count'],
            'status' => $summary['status'],
            'next_draw_label' => $summary['next_draw_date']->format('F j, Y'),
            'next_period_label' => $summary['next_period'][0]->format('M j')
                .' – '.$summary['next_period'][1]->format('M j, Y'),
            'has_winners' => $summary['has_winners'],
            'claimed_count' => $summary['claimed_count'],
            'pending_count' => $summary['pending_count'],
            'claimed_cost' => $summary['claim_costs']['claimed'],
            'pending_cost' => $summary['claim_costs']['pending'],
        ];

        $this->wheel = $service->wheelMembers($draw)
            ->map(fn ($row) => [
                'uid' => $row['user']->UserID,
                'name' => $service->displayName($row['user']),
                'short' => $service->firstName($row['user']),
                'invites' => $row['invites'],
            ])
            ->values()
            ->all();

        // The members table: everyone who earned a wheel spot this cycle,
        // cross-referenced with the drawn winners so the table can flag who
        // already won (and how many times).
        $wonByMember = SpinWinner::where('DrawID', $draw->DrawID)
            ->pluck('UserID')
            ->countBy(fn ($userID) => (int) $userID);

        $this->qualified = $service->eligibleMembers(
            $draw->period_start->copy()->startOfDay(),
            $draw->period_end->copy()->endOfDay()
        )
            ->map(fn ($row) => [
                'uid' => $row['user']->UserID,
                'name' => $service->displayName($row['user']),
                'code' => (string) ($row['user']->referralCode ?? ''),
                'address' => $row['user']->address ?? null,
                'invites' => (int) $row['invites'],
                'wins' => (int) ($wonByMember[$row['user']->UserID] ?? 0),
            ])
            ->values()
            ->all();

        $winners = $service->winnersOf($draw);

        // Resolve each winner's upline (users.uplineCode -> users.referralCode)
        // in a single query so the winners table can show who recruited them.
        $uplineCodes = $winners
            ->map(fn (SpinWinner $winner) => trim((string) ($winner->user?->uplineCode ?? '')))
            ->filter()
            ->unique()
            ->values();

        $uplines = $uplineCodes->isEmpty()
            ? collect()
            : User::whereIn('referralCode', $uplineCodes)
                ->get(['UserID', 'firstname', 'lastname', 'username', 'referralCode'])
                ->keyBy('referralCode');

        $this->winners = $winners
            ->values()
            ->map(function (SpinWinner $winner, int $index) use ($service, $uplines) {
                $uplineCode = trim((string) ($winner->user?->uplineCode ?? ''));
                $upline = $uplineCode !== '' ? $uplines->get($uplineCode) : null;

                return [
                    'WinnerID' => $winner->WinnerID,
                    'name' => $service->displayName($winner->user),
                    'address' => $winner->user?->address,
                    'code' => (string) ($winner->user->referralCode ?? ''),
                    'upline_name' => $upline ? $service->displayName($upline) : '',
                    'upline_code' => $uplineCode,
                    'prize_name' => (string) $winner->prize_name,
                    'prize_unit' => (string) $winner->prize_unit,
                    'prize_amount' => (float) $winner->prize_amount,
                    'prize_qty' => (int) ($winner->prize_qty ?: 1),
                    'spin_order' => $index + 1,
                    'drawn_at' => optional($winner->created_at)->format('M j, Y g:i A'),
                    'ledger_id' => $winner->ledger?->TransactionID,
                    'claim_status' => $winner->status === 'Claimed' ? 'Completed' : 'Pending',
                    'claimed_at' => $winner->status === 'Claimed'
                        ? optional($winner->updated_at)->format('M j, Y g:i A')
                        : null,
                ];
            })
            ->sortByDesc('spin_order')
            ->values()
            ->all();

        $this->drawDay = (string) $service->drawDay();
        $this->drawDateInput = $draw->draw_date->toDateString();
        $this->winnersCountInput = (string) (int) $draw->winners_count;
        $this->budgetTotalInput = number_format((float) $draw->pangkabuhayan_total, 2, '.', '');
        $this->claimInstructions = $service->claimInstructions();
        $this->canSpin = $this->userIsAdmin();
        $this->cycles = $this->buildCycles($service);
    }

    /**
     * The cycle picker's options: only cycles whose coverage window actually
     * collected Pangkabuhayan (see SpinWheelService::collectedCycles()).
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildCycles(SpinWheelService $service): array
    {
        $active = $service->activeDrawDate()->toDateString();
        $cycles = [];

        // Windows that collected Pangkabuhayan but were never opened.
        foreach ($service->collectedCycles() as $cycle) {
            $key = $cycle['date']->toDateString();

            $cycles[$key] = [
                'date' => $key,
                'label' => $cycle['date']->format('F j, Y'),
                'period' => $cycle['start']->format('M j').' – '.$cycle['end']->format('M j, Y'),
                'budget' => (float) $cycle['collected'],
                'winners' => $cycle['draw']
                    ? SpinWinner::where('DrawID', $cycle['draw']->DrawID)->count()
                    : 0,
                'target' => $cycle['draw'] ? (int) $cycle['draw']->winners_count : null,
            ];
        }

        // Every draw that exists — opened cycles are always selectable, even
        // when their window collected nothing.
        foreach (SpinDraw::orderByDesc('draw_date')->get() as $draw) {
            $key = $draw->draw_date->toDateString();

            $cycles[$key] = [
                'date' => $key,
                'label' => $draw->draw_date->format('F j, Y'),
                'period' => $draw->period_start->format('M j').' – '.$draw->period_end->format('M j, Y'),
                'budget' => (float) $draw->pangkabuhayan_total,
                'winners' => SpinWinner::where('DrawID', $draw->DrawID)->count(),
                'target' => (int) $draw->winners_count,
            ];
        }

        return collect($cycles)
            ->map(fn (array $cycle) => $cycle + ['is_current' => $cycle['date'] === $active])
            ->sortByDesc('date')
            ->values()
            ->all();
    }

    private function currentDraw(): SpinDraw
    {
        $service = $this->service();

        return $service->ensureDraw(
            $this->drawDate ? Carbon::parse($this->drawDate) : $service->activeDrawDate()
        );
    }

    private function userIsAdmin(): bool
    {
        $user = Auth::user();

        return $user !== null
            && in_array((int) $user->RoleID, self::ADMIN_ROLES, true);
    }

    private function service(): SpinWheelService
    {
        return app(SpinWheelService::class);
    }

    public function render()
    {
        return view('livewire.components.spin-wheel');
    }
}
