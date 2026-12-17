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
        Schema::table('pending_receipt_image_deletions', function (Blueprint $table): void {
            $table->timestamp('delete_after')->nullable()->index()->after('image_key');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pending_receipt_image_deletions', function (Blueprint $table): void {
            $table->dropIndex(['delete_after']);
            $table->dropColumn('delete_after');
        });
    }
};
