<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A satellite package (Bronze / Silver / Gold): its price and how many free
 * members it brings. Satellite applications pick one of these rows.
 */
class SatelliteType extends Model
{
    protected $table = 'satellite_types';

    protected $primaryKey = 'SatelliteTypeID';

    protected $fillable = [
        'type_name',
        'amount',
        'free_members',
        'status',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function satellites(): HasMany
    {
        return $this->hasMany(Satellite::class, 'satellite_typeID', 'SatelliteTypeID');
    }
}
