<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SpinDraw extends Model
{
    protected $table = 'spin_draws';

    protected $primaryKey = 'DrawID';

    protected $fillable = [
        'draw_date',
        'period_start',
        'period_end',
        'pangkabuhayan_total',
        'winners_count',
        'status',
        'AnnouncementID',
    ];

    protected $casts = [
        'draw_date' => 'date',
        'period_start' => 'date',
        'period_end' => 'date',
        'pangkabuhayan_total' => 'decimal:2',
        'winners_count' => 'integer',
    ];

    /*
    |--------------------------------------------------------------------------
    | Winners drawn for this cycle
    |--------------------------------------------------------------------------
    */

    public function winners()
    {
        return $this->hasMany(SpinWinner::class, 'DrawID', 'DrawID')
            ->orderBy('WinnerID');
    }

    /*
    |--------------------------------------------------------------------------
    | Dashboard announcement listing this cycle's winners
    |--------------------------------------------------------------------------
    */

    public function announcement()
    {
        return $this->belongsTo(NewsUpdate::class, 'AnnouncementID', 'ID');
    }
}
