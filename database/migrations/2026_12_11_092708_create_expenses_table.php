<?php

declare(strict_types=1);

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
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->decimal('amount', 15, 2);
            $table->string('currency');
            $table->decimal('exchange_rate', 15, 4);
            $table->string('rate_source');
            $table->decimal('amount_usd', 15, 2);
            $table->foreignId('category_id')->constrained();
            $table->string('payment_method');
            $table->date('spent_on')->index();
            $table->string('notes', 500)->nullable();
            $table->uuid('client_uuid')->unique();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
