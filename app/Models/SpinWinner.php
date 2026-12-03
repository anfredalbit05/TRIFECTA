<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SpinWinner extends Model
{
    protected $table = 'spin_winners';

    protected $primaryKey = 'WinnerID';

    protected $fillable = [
        'DrawID',
        'UserID',
        'prize_name',
        'prize_unit',
        'prize_amount',
        'prize_qty',
        'DrawnBy',
        'status',
    ];

    protected $casts = [
        'prize_amount' => 'decimal:2',
        'prize_qty' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'UserID', 'UserID');
    }

    public function draw()
    {
        return $this->belongsTo(SpinDraw::class, 'DrawID', 'DrawID');
    }

    public function drawnBy()
    {
        return $this->belongsTo(User::class, 'DrawnBy', 'UserID');
    }

    /**
     * The Pangkabuhayan expense booked for this prize (Source 'PK', negative
     * amount) — linked only through the ledger's DrawID + RefID, never stored
     * here. SpinWheelService::winnersOf() attaches it by win order; the claim
     * state itself lives on this row's `status` column.
     */
    public function ledger()
    {
        return $this->hasOne(Ledger::class, 'DrawID', 'DrawID')
            ->where('Source', 'PK')
            ->where('RefID', (string) $this->UserID)
            ->orderBy('TransactionID');
    }
}
