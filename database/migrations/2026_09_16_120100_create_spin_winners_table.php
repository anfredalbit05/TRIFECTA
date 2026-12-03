<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every winner produced by a Spin the Wheel cycle — one row per prize
     * unit handed out.
     *
     * UserID / DrawnBy are intentionally plain indexed columns (no foreign
     * keys): users can be hard-deleted from the masterlist and a deleted
     * account must never break — or silently cascade away — the draw history.
     */
    public function up(): void
    {
        if (Schema::hasTable('spin_winners')) {
            return;
        }

        Schema::create('spin_winners', function (Blueprint $table) {
            $table->id('WinnerID');

            $table->unsignedBigInteger('DrawID');
            $table->unsignedBigInteger('UserID');

            // Prize snapshot at the moment of the win, taken from
            // `spin_prizes` (name, unit, price and how many units given).
            $table->string('prize_name')->nullable();
            $table->string('prize_unit', 50)->nullable();
            $table->decimal('prize_amount', 12, 2)->nullable();
            $table->unsignedInteger('prize_qty')->default(1);

            $table->unsignedBigInteger('DrawnBy')->nullable();

            // Release state of the prize: Unclaimed until it is handed over
            // (the Pangkabuhayan disbursement is posted on claim).
            $table->enum('status', ['Unclaimed', 'Claimed'])->default('Unclaimed');

            $table->timestamps();

            $table->foreign('DrawID')
                ->references('DrawID')
                ->on('spin_draws')
                ->cascadeOnDelete();

            // Index name kept from the first version of the table so an
            // existing database and a fresh install match.
            $table->index('DrawID', 'spin_winners_drawid_spin_order_index');
            $table->index('UserID');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spin_winners');
    }
};
