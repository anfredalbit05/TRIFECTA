<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * satellites.satelliteID held by a user. 0 means "this user does not
     * belong to a satellite"; a satellite member (RoleID 12) carries the id
     * of the satellite row created with its application, and the free members
     * provisioned under it carry the same id.
     */
    public function up(): void
    {
        if (Schema::hasColumn('users', 'SatelliteID')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('SatelliteID')
                ->default(0)
                ->after('BranchID')
                ->index();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'SatelliteID')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('SatelliteID');
        });
    }
};
