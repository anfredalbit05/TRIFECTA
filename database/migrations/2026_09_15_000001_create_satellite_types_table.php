<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The kinds of satellite office and their activation price / free-member
     * allowance. `satellites.satellite_typeID` points at this table (indexed
     * only, no foreign key), so it is created just before `satellites`.
     */
    public function up(): void
    {
        if (Schema::hasTable('satellite_types')) {
            return;
        }

        Schema::create('satellite_types', function (Blueprint $table) {
            $table->id('SatelliteTypeID');

            $table->string('type_name', 50)->unique();

            $table->decimal('amount', 12, 2);
            $table->unsignedInteger('free_members')->default(0);

            $table->enum('status', ['Active', 'Inactive'])->default('Active');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('satellite_types');
    }
};
