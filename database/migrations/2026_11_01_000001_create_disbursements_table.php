<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Money paid OUT to implementers/investors, drawn from a collected
     * membership fee (FeeID). Every row is mirrored in `ledgers` with
     * Source 'DB' and a NEGATIVE amount:
     *   status 0 (Unposted) -> ledger Pending
     *   status 1 (Posted)   -> ledger Completed
     *   status 2 (Void)     -> ledger Cancelled
     *
     * `WinnerID` links a row back to the Spin the Wheel winner it paid out,
     * so a spin prize shows up here as a Pangkabuhayan deduction and stays
     * traceable (Posted when the prize is claimed, removed when the spin is
     * undone).
     *
     * The rows are immutable history — never deleted — so the FK uses
     * CASCADE exactly as the user's final DDL specifies (a fee deletion
     * would take its disbursements with it; fees are not deletable in
     * the UI, so this only guards against direct SQL removals).
     */
    public function up(): void
    {
        if (Schema::hasTable('disbursements')) {
            return;
        }

        Schema::create('disbursements', function (Blueprint $table) {
            $table->id('DID');

            // membership_fees.FeeID is a VARCHAR business key ('FEE001'…),
            // so the FK must be a string too.
            $table->string('FeeID')->nullable();

            $table->decimal('amount', 12, 2);

            $table->longText('remarks')->nullable();

            // Spin the Wheel prize this payout released, when it is one.
            $table->unsignedBigInteger('WinnerID')->nullable();
            $table->index('WinnerID');

            // 0 = Unposted, 1 = Posted, 2 = Void.
            $table->integer('status')->default(0);

            // Audit trail: which user recorded the disbursement.
            $table->unsignedBigInteger('createdby')->nullable();

            $table->timestamps();

            $table->foreign('FeeID', 'disbursements_FEEID_foreign')
                ->references('FeeID')->on('membership_fees')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();

            $table->foreign('createdby', 'disbursements_created_by_foreign')
                ->references('UserID')->on('users')
                ->cascadeOnUpdate()
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('disbursements');
    }
};
