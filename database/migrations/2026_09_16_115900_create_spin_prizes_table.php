<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The prize catalogue for Spin the Wheel.
     *
     * Every cycle draws one unit of a prize, so `qty` is both the stock on the
     * shelf and the weight used when a prize is picked at random.
     */
    public function up(): void
    {
        if (Schema::hasTable('spin_prizes')) {
            return;
        }

        Schema::create('spin_prizes', function (Blueprint $table) {
            $table->id('SpinPrizeID');

            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->enum('category', ['Rice', 'Grocery', 'Umbrella', 'Cash']);
            $table->string('unit', 50);

            $table->decimal('price_per_unit', 12, 2)->default(0);
            $table->unsignedInteger('qty')->default(0);

            $table->enum('status', ['Active', 'Inactive'])->default('Active');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spin_prizes');
    }
};
