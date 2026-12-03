<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One prize in the Pangkabuhayan Spin the Wheel catalogue.
 *
 * `qty` is the stock left to give away. Every spin takes one unit off the
 * shelf, and the sum of the remaining quantities is the number of draws the
 * wheel still has to make — see SpinWheelService::prizeStock().
 */
class SpinPrize extends Model
{
    protected $table = 'spin_prizes';

    protected $primaryKey = 'SpinPrizeID';

    protected $fillable = [
        'name',
        'description',
        'category',
        'unit',
        'price_per_unit',
        'qty',
        'status',
    ];

    protected $casts = [
        'price_per_unit' => 'decimal:2',
        'qty' => 'integer',
    ];

    /** Prizes that can still be won: active and in stock. */
    public function scopeAvailable($query)
    {
        return $query->where('status', 'Active')->where('qty', '>', 0);
    }
}
