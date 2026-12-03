<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Disbursement extends Model
{
    protected $table = 'disbursements';

    protected $primaryKey = 'DID';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $fillable = [
        'FeeID',
        'amount',
        'remarks',
        'WinnerID', // set when the row is a Spin the Wheel prize payout
        'CreatedBy', // audit: users.UserID of whoever recorded the row
        'created_at', // record date
    ];

    /** The spin_winners row this payout released, when it is a spin prize. */
    public function spinWinner(): BelongsTo
    {
        return $this->belongsTo(SpinWinner::class, 'WinnerID', 'WinnerID');
    }

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    /** Membership-fee fund this disbursement draws from (FeeID is a varchar code). */
    public function fee(): BelongsTo
    {
        return $this->belongsTo(MembershipFee::class, 'FeeID', 'FeeID');
    }

    /** The user who recorded this disbursement. */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'CreatedBy', 'UserID');
    }

    /** Total disbursed out of a fee fund. */
    public static function disbursedForFee(string $feeId): float
    {
        return (float) static::where('FeeID', $feeId)->sum('amount');
    }
}
