<div class="sw-board" wire:key="spin-wheel-board" x-data="{
    rotation: 0,
    spinning: false,
    revealed: false,
    async startSpin() {
        if (this.spinning) return;
        this.spinning = true;
        this.revealed = false;

        await $wire.spin();

        const win = $wire.lastWin;

        if (! win) {
            this.spinning = false;
            return;
        }

        const total = Math.max(1, $wire.spinTotal ?? 1);
        const index = $wire.spinIndex ?? 0;
        const segment = 360 / total;
        const jitter = (Math.random() - 0.5) * segment * 0.5;
        let next = -((index + 0.5) * segment + jitter);

        while (next < this.rotation + 360 * 6) next += 360;

        this.rotation = next;

        setTimeout(() => {
            this.spinning = false;
            this.revealed = true;
            $wire.announceWinner();

            setTimeout(() => {
                $wire.refreshWheel().then(() => { this.revealed = false; });
            }, 3200);
        }, 4600);
    }
}">

    {{-- =========================
         BOARD HEADER
    ========================== --}}
    <header class="sw-hero">
        <div class="sw-hero-copy">
            <span class="sw-kicker">Pangkabuhayan · Member raffle</span>
            <h1>Spin the Wheel</h1>
            <p>
                Every member with RoleID 5, 6, 7 or 8 who invited at least one downline this cycle
                gets a segment. The draw is made on the
                {{ \App\Services\SpinWheelService::ordinal((int) $this->drawDay) }} of the month.
            </p>
        </div>

        <dl class="sw-hero-metrics">
            <div>
                <dt>Draw date</dt>
                <dd>{{ $summary['draw_label'] ?? '—' }}</dd>
            </div>
            <div>
                <dt>Budget total</dt>
                <dd>₱{{ number_format($summary['pangkabuhayan_total'] ?? 0, 2) }}</dd>
            </div>
            <div>
                <dt>Winners</dt>
                <dd>{{ $summary['winners_count'] ?? 0 }} / {{ $summary['winners_target'] ?? 0 }}</dd>
            </div>
            <div>
                <dt>Prize stock</dt>
                <dd>{{ $summary['prize_stock'] ?? 0 }} unit(s)</dd>
            </div>
        </dl>
    </header>

    {{-- =========================
         CYCLE SWITCHER
    ========================== --}}
    <nav class="sw-cycles" aria-label="Raffle cycles">
        @forelse ($cycles as $cycle)
            <button type="button"
                wire:click="selectCycle('{{ $cycle['date'] }}')"
                class="sw-cycle {{ $cycle['date'] === $drawDate ? 'is-active' : '' }}">
                <strong>{{ $cycle['label'] }}</strong>
                <span>
                    ₱{{ number_format($cycle['budget'], 2) }}
                    @if ($cycle['winners'] > 0)
                        · {{ $cycle['winners'] }}/{{ $cycle['target'] }} drawn
                    @elseif ($cycle['is_current'])
                        · current
                    @endif
                </span>
            </button>
        @empty
            <p class="sw-cycles-empty">No cycle yet — open one below.</p>
        @endforelse
    </nav>

    @if ($canSpin)
        <div class="sw-open-cycle">
            <div>
                @include('livewire.partials.ymd-picker', ['model' => 'newDrawDate', 'label' => 'Open or create a cycle', 'title' => 'Select Draw Date'])
            </div>
            <button type="button" wire:click="openCycle" wire:loading.attr="disabled" class="sw-btn sw-btn--ghost">
                Open cycle
            </button>
            @error('newDrawDate')<small class="sw-error">{{ $message }}</small>@enderror
        </div>
    @endif

    <div class="sw-grid">

        {{-- =========================
             THE DRAW
        ========================== --}}
        <section class="sw-card sw-draw-card">

            <div class="sw-card-head">
                <div>
                    <h2>The draw</h2>
                    <p>Covering {{ $summary['period_label'] ?? '—' }}</p>
                </div>
                <span class="sw-chip">{{ count($wheel) }} on wheel</span>
            </div>

            @php
                $total = count($wheel);
                $cx = 210;
                $cy = 210;
                $r = 188;
                $seg = $total > 0 ? 360 / $total : 360;
                $labelRadius = $r * 0.74;
                $showLabels = $total > 0 && $total <= 44;
                $arc = $total > 0 ? (2 * M_PI * $labelRadius) / $total : 0;
                $fontSize = $total > 0 ? min(11, max(5.5, $arc / 3.6)) : 11;
                $maxChars = $total > 0 ? max(4, min(11, (int) floor($arc / ($fontSize * 0.6)))) : 8;
                $palette = [
                    'var(--sw-seg-1)', 'var(--sw-seg-2)', 'var(--sw-seg-3)', 'var(--sw-seg-4)',
                    'var(--sw-seg-5)', 'var(--sw-seg-6)', 'var(--sw-seg-7)', 'var(--sw-seg-8)',
                ];
            @endphp

            <div class="sw-stage">
                <span class="sw-pointer" aria-hidden="true"></span>

                <div class="sw-disc"
                    :style="`transform:rotate(${rotation}deg);transition:${spinning ? 'transform 4.5s cubic-bezier(.14,.72,.12,1)' : 'none'}`">
                    <svg viewBox="0 0 420 420" role="img" aria-label="Raffle wheel with {{ $total }} members">
                        <circle cx="{{ $cx }}" cy="{{ $cy }}" r="{{ $r + 8 }}" fill="var(--sw-rim)" />

                        @if ($total === 1)
                            <circle cx="{{ $cx }}" cy="{{ $cy }}" r="{{ $r }}" style="fill: {{ $palette[0] }}" />
                        @elseif ($total > 1)
                            @foreach ($wheel as $i => $member)
                                @php
                                    $start = -90 + ($i * $seg);
                                    $end = $start + $seg;
                                    $x0 = $cx + ($r * cos(deg2rad($start)));
                                    $y0 = $cy + ($r * sin(deg2rad($start)));
                                    $x1 = $cx + ($r * cos(deg2rad($end)));
                                    $y1 = $cy + ($r * sin(deg2rad($end)));
                                    $largeArc = $seg > 180 ? 1 : 0;
                                    $mid = ($i + 0.5) * $seg;
                                    $flip = $mid > 90 && $mid < 270 ? 180 : 0;
                                @endphp

                                <path d="M {{ $cx }} {{ $cy }} L {{ round($x0, 2) }} {{ round($y0, 2) }} A {{ $r }} {{ $r }} 0 {{ $largeArc }} 1 {{ round($x1, 2) }} {{ round($y1, 2) }} Z"
                                    style="fill: {{ $palette[$i % count($palette)] }}" stroke="#ffffff" stroke-width="1.5" />

                                @if ($showLabels)
                                    <text x="{{ $cx }}" y="{{ round($cy - $labelRadius, 2) }}"
                                        transform="rotate({{ round($mid, 2) }},{{ $cx }},{{ $cy }}) rotate({{ $flip }},{{ $cx }},{{ round($cy - $labelRadius, 2) }})"
                                        text-anchor="middle" dominant-baseline="middle"
                                        font-size="{{ round($fontSize, 2) }}" font-weight="700"
                                        fill="#ffffff" stroke="#00000066" stroke-width="1.2" paint-order="stroke">
                                        {{ \Illuminate\Support\Str::limit($member['short'], $maxChars, '…') }}
                                    </text>
                                @endif
                            @endforeach
                        @endif

                        <circle cx="{{ $cx }}" cy="{{ $cy }}" r="46" fill="#ffffff" stroke="var(--sw-rim)" stroke-width="6" />
                        <text x="{{ $cx }}" y="{{ $cy - 4 }}" text-anchor="middle" font-size="11" font-weight="800"
                            style="fill: var(--color-primary); letter-spacing: .08em">TRIFECTA</text>
                        <text x="{{ $cx }}" y="{{ $cy + 12 }}" text-anchor="middle" font-size="9" fill="#64748B">
                            {{ $total }} segment{{ $total === 1 ? '' : 's' }}
                        </text>
                    </svg>
                </div>

                {{-- WINNER REVEAL --}}
                <div x-show="revealed" x-cloak
                    x-transition:enter="transition ease-out duration-500"
                    x-transition:enter-start="opacity-0 scale-90"
                    x-transition:enter-end="opacity-100 scale-100"
                    class="sw-reveal">
                    <span class="sw-reveal-flag">Winner</span>
                    <h3 x-text="$wire.lastWin?.name ?? ''"></h3>
                    <p x-text="'Spin #' + ($wire.lastWin?.spin_order ?? '') + ' · ' + ($wire.lastWin?.prize_name ?? '')"></p>
                    <small x-text="($wire.lastWin?.prize_qty ?? 1) + ' ' + (($wire.lastWin?.prize_unit) || 'unit') + ' · ₱' + Number($wire.lastWin?.prize_amount ?? 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })"></small>
                </div>
            </div>

            <div class="sw-draw-foot">
                @if ($errorMessage)
                    <p class="sw-alert">{{ $errorMessage }}</p>
                @endif

                @if ($total === 0)
                    <p class="sw-note">
                        Nobody qualified for this cycle yet. A member needs RoleID 5–8 and at least one
                        invited downline whose Pangkabuhayan share was collected in the window.
                    </p>
                @elseif (! $canSpin)
                    <p class="sw-note">
                        🎟️ The wheel is operated by the administrators on {{ $summary['draw_label'] ?? '' }}.
                    </p>
                @elseif (($summary['remaining_slots'] ?? 0) <= 0)
                    <p class="sw-note sw-note--done">
                        ✅ All {{ $summary['winners_target'] ?? 0 }} winners for this cycle have been drawn.
                    </p>
                @else
                    <button type="button" @click="startSpin()" :disabled="spinning"
                        wire:loading.attr="disabled" wire:target="spin"
                        class="sw-spin-btn">
                        <span x-show="! spinning">Spin for winner #{{ ($summary['winners_count'] ?? 0) + 1 }}</span>
                        <span x-show="spinning" x-cloak>Spinning the wheel…</span>
                    </button>

                    <p class="sw-note">
                        {{ $summary['remaining_slots'] ?? 0 }} of {{ $summary['winners_target'] ?? 0 }} winner(s) left ·
                        {{ $summary['prize_stock'] ?? 0 }} prize unit(s) on the shelf
                        worth ₱{{ number_format($summary['prize_stock_value'] ?? 0, 2) }}
                    </p>
                @endif
            </div>
        </section>

        {{-- =========================
             SIDE PANEL
        ========================== --}}
        <aside class="sw-side">

            <section class="sw-card">
                <div class="sw-card-head">
                    <div>
                        <h2>Cycle totals</h2>
                        <p>{{ $summary['draw_label'] ?? '—' }}</p>
                    </div>
                    @php
                        $cycleOpen = ($summary['status'] ?? 'Pending') !== 'Completed'
                            || ($summary['remaining_slots'] ?? 0) > 0;
                    @endphp
                    <span class="sw-chip {{ $cycleOpen ? '' : 'is-gold' }}">
                        {{ $cycleOpen ? 'Open' : 'Completed' }}
                    </span>
                </div>

                <dl class="sw-stats">
                    <div>
                        <dt>Budget total</dt>
                        <dd>₱{{ number_format($summary['pangkabuhayan_total'] ?? 0, 2) }}</dd>
                    </div>
                    <div>
                        <dt>Prize stock</dt>
                        <dd>{{ $summary['prize_stock'] ?? 0 }} unit(s)</dd>
                    </div>
                    <div>
                        <dt>Winners</dt>
                        <dd>{{ $summary['winners_count'] ?? 0 }} / {{ $summary['winners_target'] ?? 0 }}</dd>
                    </div>
                    <div>
                        <dt>Claimed</dt>
                        <dd>{{ $summary['claimed_count'] ?? 0 }} · ₱{{ number_format($summary['claimed_cost'] ?? 0, 2) }}</dd>
                    </div>
                </dl>

                <p class="sw-footnote">
                    Next draw <strong>{{ $summary['next_draw_label'] ?? '—' }}</strong>
                    (covering {{ $summary['next_period_label'] ?? '—' }}).
                </p>
            </section>

            @if ($canSpin)
                <section class="sw-card">
                    <div class="sw-card-head">
                        <div>
                            <h2>Draw setup</h2>
                            <p>{{ $this->derivedSchedule() }}</p>
                        </div>
                    </div>

                    @if (! ($summary['has_winners'] ?? false))
                        <div class="sw-form">
                            <div class="sw-field-row">
                                <div class="sw-field">
                                    @include('livewire.partials.ymd-picker', ['model' => 'drawDateInput', 'label' => 'Draw date', 'title' => 'Select Draw Date'])
                                    @error('drawDateInput')<small>{{ $message }}</small>@enderror
                                </div>
                                <label class="sw-field">
                                    <span>How many winners</span>
                                    <input type="number" min="1" max="1000" step="1"
                                        wire:model.live.debounce.300ms="winnersCountInput">
                                    @error('winnersCountInput')<small>{{ $message }}</small>@enderror
                                </label>
                            </div>

                            <label class="sw-field">
                                <span>Budget total (₱)</span>
                                <input type="number" min="0" step="0.01"
                                    wire:model.live.debounce.300ms="budgetTotalInput">
                                @error('budgetTotalInput')<small>{{ $message }}</small>@enderror
                            </label>

                            <p class="sw-preview">
                                <strong>{{ (int) ($summary['winners_target'] ?? 0) }} winner(s)</strong>
                                · {{ $summary['prize_stock'] ?? 0 }} prize unit(s) on the shelf
                                <span>
                                    Covering {{ $summary['period_label'] ?? '—' }} ·
                                    {{ $summary['eligible_count'] ?? 0 }} member(s) qualified
                                </span>
                            </p>

                            <div class="sw-actions">
                                <button type="button" wire:click="saveDrawSetup" wire:loading.attr="disabled" class="sw-btn">
                                    Save draw setup
                                </button>
                            </div>
                        </div>
                    @else
                        <p class="sw-footnote">
                            This cycle is already spinning, so its date, winners and budget are locked.
                        </p>
                    @endif

                    {{-- PRIZE STOCK — every unit is one spin (spin_prizes) --}}
                    <div class="sw-prizes">
                        <p class="sw-prizes-head">
                            <span>Prizes on the shelf</span>
                            <small>
                                {{ $summary['prize_stock'] ?? 0 }} unit(s) ·
                                ₱{{ number_format($summary['prize_stock_value'] ?? 0, 2) }} total
                            </small>
                        </p>

                        @forelse ($summary['prizes'] ?? [] as $prize)
                            <div class="sw-prize-row">
                                <div>
                                    <strong>{{ $prize['name'] }}</strong>
                                    <small>
                                        {{ $prize['category'] }} · {{ $prize['unit'] }}
                                        · ₱{{ number_format($prize['price'], 2) }} each
                                    </small>
                                </div>
                                <span class="sw-prize-qty">{{ $prize['qty'] }}</span>
                            </div>
                        @empty
                            <p class="sw-note">
                                No prize has stock left — add quantities to the Spin prizes table before spinning.
                            </p>
                        @endforelse
                    </div>

                    <details class="sw-details">
                        <summary>Monthly draw day (1–28)</summary>

                        <label class="sw-field">
                            <span>Day the wheel is drawn</span>
                            <input type="number" min="1" max="28" step="1"
                                wire:model.live.debounce.300ms="drawDay">
                            @error('drawDay')<small>{{ $message }}</small>@enderror
                        </label>
                        <button type="button" wire:click="saveDrawDay" wire:loading.attr="disabled" class="sw-btn sw-btn--ghost">
                            Save draw day
                        </button>
                    </details>

                    <details class="sw-details">
                        <summary>Prize claim instructions</summary>

                        <textarea rows="6" wire:model="claimInstructions"></textarea>
                        @error('claimInstructions')<small class="sw-error">{{ $message }}</small>@enderror
                        <button type="button" wire:click="saveClaimInstructions" wire:loading.attr="disabled" class="sw-btn sw-btn--ghost">
                            Save instructions
                        </button>
                    </details>
                </section>
            @endif
        </aside>
    </div>

    {{-- =========================
         WINNERS TABLE
    ========================== --}}
    <section class="sw-card sw-table-card">
        <div class="sw-card-head">
            <div>
                <h2>Winners</h2>
                <p>{{ count($this->filteredWinners()) }} of {{ count($winners) }} shown for {{ $summary['draw_label'] ?? '—' }}</p>
            </div>

            <div class="sw-table-tools">
                <input type="text" wire:model.live.debounce.300ms="winnerNameFilter"
                    placeholder="Search name or code…">
                <select wire:model.live="winnerStatus">
                    <option value="all">All claims</option>
                    <option value="claimed">Claimed</option>
                    <option value="pending">Pending claim</option>
                </select>
            </div>
        </div>

        @if (count($winners) === 0)
            <p class="sw-empty">No winners have been drawn for this cycle yet.</p>
        @elseif (count($this->filteredWinners()) === 0)
            <p class="sw-empty">No winners match the current filters.</p>
        @else
            <div class="sw-table-wrap">
                <table class="sw-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Winner</th>
                            <th>Agent</th>
                            <th>Prize</th>
                            <th class="is-right">Amount</th>
                            <th class="is-center">Qty</th>
                            <th>Drawn</th>
                            <th>Claim</th>
                            @if ($canSpin)<th class="is-right">Actions</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->filteredWinners() as $winner)
                            <tr>
                                <td class="sw-order">{{ $winner['spin_order'] }}</td>
                                <td>
                                    <strong>{{ $winner['name'] }}</strong>
                                    <small>{{ $winner['code'] }}</small>
                                </td>
                                <td>
                                    @if ($winner['upline_name'])
                                        {{ $winner['upline_name'] }}
                                        <small>{{ $winner['upline_code'] }}</small>
                                    @else
                                        <span class="sw-muted">—</span>
                                    @endif
                                </td>
                                <td>{{ $winner['prize_name'] }}</td>
                                <td class="is-right">₱{{ number_format($winner['prize_amount'], 2) }}</td>
                                <td class="is-center">{{ $winner['prize_qty'] }} {{ $winner['prize_unit'] }}</td>
                                <td>{{ $winner['drawn_at'] }}</td>
                                <td>
                                    @if (($winner['claim_status'] ?? 'Pending') === 'Completed')
                                        <span class="sw-badge is-ok">Claimed</span>
                                        @if ($winner['claimed_at'])
                                            <small>{{ $winner['claimed_at'] }}</small>
                                        @endif
                                    @else
                                        <span class="sw-badge is-warn">Pending</span>
                                    @endif
                                    @if ($canSpin && $winner['ledger_id'])
                                        <small>PK #{{ $winner['ledger_id'] }}</small>
                                    @endif
                                </td>
                                @if ($canSpin)
                                    <td class="is-right">
                                        <div class="sw-row-actions">
                                            @if (($winner['claim_status'] ?? 'Pending') !== 'Completed')
                                                <button type="button"
                                                    @click.prevent="
                                                        Swal.fire({
                                                            title: 'Tag this prize as claimed?',
                                                            text: 'Its ₱{{ number_format($winner['prize_amount'], 2) }} Pangkabuhayan ledger entry becomes Completed.',
                                                            icon: 'question',
                                                            showCancelButton: true,
                                                            confirmButtonText: 'Yes, mark claimed',
                                                            cancelButtonText: 'Cancel',
                                                            confirmButtonColor: 'var(--color-primary)',
                                                            cancelButtonColor: '#64748B',
                                                            reverseButtons: true
                                                        }).then((result) => {
                                                            if (result.isConfirmed) $wire.markClaimed({{ $winner['WinnerID'] }});
                                                        });
                                                    "
                                                    class="sw-btn sw-btn--tiny">Mark claimed</button>
                                            @endif
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($canSpin)
            <div class="sw-table-foot">
                <p>
                    Every winner books the price of the prize they drew as a
                    <strong>Pangkabuhayan expense</strong> (Source PK, RefID = member ID, DrawID = this cycle)
                    and stays Unclaimed until released.
                    Claimed ₱{{ number_format($summary['claimed_cost'] ?? 0, 2) }} ·
                    pending ₱{{ number_format($summary['pending_cost'] ?? 0, 2) }}.
                </p>

                <div class="sw-actions">
                    @if (($summary['pending_count'] ?? 0) > 0)
                        <button type="button"
                            @click.prevent="
                                Swal.fire({
                                    title: 'Tag all pending prizes as claimed?',
                                    text: 'Tag all {{ $summary['pending_count'] }} pending prize(s) in this cycle as claimed?',
                                    icon: 'question',
                                    showCancelButton: true,
                                    confirmButtonText: 'Yes, mark all claimed',
                                    cancelButtonText: 'Cancel',
                                    confirmButtonColor: 'var(--color-primary)',
                                    cancelButtonColor: '#64748B',
                                    reverseButtons: true
                                }).then((result) => {
                                    if (result.isConfirmed) $wire.markAllClaimed();
                                });
                            "
                            class="sw-btn">Mark all {{ $summary['pending_count'] }} claimed</button>
                    @endif

                    <button type="button"
                        @click.prevent="
                            Swal.fire({
                                title: 'Undo the last spin?',
                                text: 'Remove the most recent winner from this cycle?',
                                icon: 'warning',
                                showCancelButton: true,
                                confirmButtonText: 'Yes, undo it',
                                cancelButtonText: 'Cancel',
                                confirmButtonColor: 'var(--color-primary)',
                                cancelButtonColor: '#64748B',
                                reverseButtons: true
                            }).then((result) => {
                                if (result.isConfirmed) $wire.undoLast();
                            });
                        "
                        class="sw-btn sw-btn--danger">Undo last spin</button>
                </div>
            </div>
        @endif
    </section>

    {{-- =========================
         MEMBERS TABLE
    ========================== --}}
    <section class="sw-card sw-table-card">
        <div class="sw-card-head">
            <div>
                <h2>Members on the wheel</h2>
                <p>
                    RoleID 5–8 with at least one invited downline in {{ $summary['period_label'] ?? '—' }} —
                    a member leaves the wheel once they win.
                </p>
            </div>

            <div class="sw-table-tools">
                <input type="text" wire:model.live.debounce.300ms="memberSearch"
                    placeholder="Search name or code…">
            </div>
        </div>

        @if (count($qualified) === 0)
            <p class="sw-empty">No member qualified for this cycle.</p>
        @elseif (count($this->filteredQualified()) === 0)
            <p class="sw-empty">No member matches “{{ $this->memberSearch }}”.</p>
        @else
            <div class="sw-table-wrap">
                <table class="sw-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Member</th>
                            <th>Referral code</th>
                            <th class="is-center">Invites</th>
                            <th>Address</th>
                            <th class="is-center">Won</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->filteredQualified() as $index => $member)
                            <tr>
                                <td class="sw-order">{{ $index + 1 }}</td>
                                <td><strong>{{ $member['name'] }}</strong></td>
                                <td>{{ $member['code'] }}</td>
                                <td class="is-center">{{ $member['invites'] }}</td>
                                <td>
                                    @if ($member['address'])
                                        {{ $member['address'] }}
                                    @else
                                        <span class="sw-muted">No address</span>
                                    @endif
                                </td>
                                <td class="is-center">
                                    @if ($member['wins'] > 0)
                                        <span class="sw-badge is-gold">{{ $member['wins'] }}×</span>
                                    @else
                                        <span class="sw-muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
