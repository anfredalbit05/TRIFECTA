<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Occupation categories (Employed, Self-employed, …). Referenced by
     * `users.employment_type_id` and `activations.employment_type_id`, so this
     * table is created before either of them.
     */
    public function up(): void
    {
        if (Schema::hasTable('employment_types')) {
            return;
        }

        Schema::create('employment_types', function (Blueprint $table) {
            $table->id('employment_type_id');

            $table->string('name', 100)->unique();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employment_types');
    }
};
