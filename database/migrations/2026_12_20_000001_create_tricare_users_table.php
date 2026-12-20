<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('tricare_users')) {
            return;
        }

        Schema::create('tricare_users', function (Blueprint $table) {
            $table->id('UserID');

            $table->unsignedBigInteger('BranchID')->nullable()->index();

            // Account
            $table->string('username', 50)->unique();
            $table->string('password');

            // Personal Information
            $table->string('lastname', 100);
            $table->string('firstname', 100);
            $table->string('middlename', 100)->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('civilstatus', 20)->nullable();
            $table->date('birthdate')->nullable();
            $table->string('contactno', 20)->nullable();
            $table->text('address')->nullable();
            $table->string('occupation', 255)->nullable();
            $table->string('beneficiary', 255)->nullable();
            $table->string('email', 255)->nullable()->unique();

            // Role / Account Settings
            $table->unsignedBigInteger('RoleID')->index();
            $table->string('position', 255)->default('TRICARE Insurance');
            $table->enum('status', ['Active', 'Inactive', 'Suspended'])->default('Inactive');

            $table->rememberToken();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tricare_users');
    }
};
