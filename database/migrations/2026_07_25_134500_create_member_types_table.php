<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membership categories (Regular, Associate, …). Referenced by
     * `users.member_type_id` and `activations.member_type_id`, so this table
     * is created before either of them.
     */
    public function up(): void
    {
        if (Schema::hasTable('member_types')) {
            return;
        }

        Schema::create('member_types', function (Blueprint $table) {
            $table->id('member_type_id');

            $table->string('name', 100)->unique();

            $table->enum('status', ['Active', 'Inactive'])->default('Active');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_types');
    }
};
