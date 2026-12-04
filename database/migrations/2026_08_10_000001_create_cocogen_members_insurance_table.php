<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The COCOGEN group insurance enrolment of a member — one row per member
     * (`UserID` is unique), carrying the declared beneficiary and plan.
     */
    public function up(): void
    {
        if (Schema::hasTable('cocogen_members_insurance')) {
            return;
        }

        Schema::create('cocogen_members_insurance', function (Blueprint $table) {
            $table->id('CocogenID');

            $table->unsignedBigInteger('UserID')->unique();

            $table->string('member_name');
            $table->string('beneficiary_name')->nullable();

            $table->text('address')->nullable();
            $table->date('birthdate')->nullable();
            $table->string('civil_status', 30)->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('occupation')->nullable();
            $table->string('contact_number', 30)->nullable();

            $table->string('plan', 100)->nullable();
            $table->decimal('amount', 12, 2)->default(0);

            $table->timestamps();

            $table->foreign('UserID', 'cocogen_members_insurance_user_fk')
                ->references('UserID')->on('users')
                ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cocogen_members_insurance');
    }
};
