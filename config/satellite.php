<?php

/*
|--------------------------------------------------------------------------
| Satellite memberships
|--------------------------------------------------------------------------
|
| Single source of truth for the satellite tier lookup and for how many
| FREE members (RoleID 4) a satellite receives once its own activation is
| approved. SatelliteModal picks the tier, satellites.satellite_typeID
| stores it, and ActivationApprovalService provisions the free members.
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | satellites.satellite_typeID → tier label
    |--------------------------------------------------------------------------
    */
    'tier_by_type' => [
        6 => 'Bronze',
        7 => 'Silver',
        8 => 'Gold',
    ],

    /*
    |--------------------------------------------------------------------------
    | Free members provisioned per tier
    |--------------------------------------------------------------------------
    */
    'free_slots' => [
        'Bronze' => 20,
        'Silver' => 40,
        'Gold' => 80,
    ],

    /*
    |--------------------------------------------------------------------------
    | Satellite commissions (flat, per free member)
    |--------------------------------------------------------------------------
    | SDC  Satellite Direct Commission  — 50 for every free member the package
    |      brings, booked when the satellite membership is approved.
    | SPF  Satellite Provident Fund     — 50 for every free member, same timing.
    | SOC  Satellite Override Commission — 50 flat for every level of the
    |      satellite chain, paid when one of its free members invites a member
    |      (instead of the regular 50/40/30/20/10 override ladder).
    */
    'commissions' => [
        'SDC' => 50.00,
        'SOC' => 50.00,
        'SPF' => 50.00,
    ],

    'sdc_per_free_member' => 50.00,
    'spf_per_free_member' => 50.00,
    'soc_flat' => 50.00,

    'sdr_rates' => [
        'Bronze' => 50.00,
        'Silver' => 75.00,
        'Gold' => 100.00,
    ],

];
