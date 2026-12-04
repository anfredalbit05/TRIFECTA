<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audit trail for changes made to a member's declared beneficiaries.
     *
     * Every edit stores the old and new values side by side so a beneficiary
     * change stays reviewable. The columns are plain indexed ids (no foreign
     * keys) so a deleted beneficiary or member never breaks — or silently
     * cascades away — the history.
     */
    public function up(): void
    {
        if (Schema::hasTable('beneficiary_histories')) {
            return;
        }

        Schema::create('beneficiary_histories', function (Blueprint $table) {
            $table->id('HistoryID');

            $table->unsignedBigInteger('BeneficiaryID')->nullable();
            $table->unsignedBigInteger('UserID');

            // Created | Updated | Deleted
            $table->string('action', 20);

            $table->string('old_fullname', 150)->nullable();
            $table->date('old_birthdate')->nullable();
            $table->string('old_relationship', 50)->nullable();
            $table->tinyInteger('old_status')->nullable();

            $table->string('new_fullname', 150)->nullable();
            $table->date('new_birthdate')->nullable();
            $table->string('new_relationship', 50)->nullable();
            $table->tinyInteger('new_status')->nullable();

            // Admin who made the change.
            $table->unsignedBigInteger('changed_by')->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index('BeneficiaryID', 'idx_beneficiary_id');
            $table->index('UserID', 'idx_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beneficiary_histories');
    }
};
