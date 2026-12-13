<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $hasExpenses = DB::table('expenses')->exists();
        $ownerId = DB::table('users')->orderBy('id')->value('id');

        if ($hasExpenses && $ownerId === null) {
            throw new RuntimeException('Cannot add user_id to expenses: existing expenses found without any users.');
        }

        Schema::table('expenses', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->after('id');
        });

        if ($ownerId !== null) {
            DB::table('expenses')->whereNull('user_id')->update(['user_id' => $ownerId]);
        }

        Schema::table('expenses', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->dropUnique(['client_uuid']);
            $table->unique(['user_id', 'client_uuid']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $hasDuplicateUuids = DB::table('expenses')
            ->select('client_uuid')
            ->groupBy('client_uuid')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicateUuids) {
            throw new RuntimeException('Cannot revert user_id migration: duplicate client_uuid values exist across users.');
        }

        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropUnique(['user_id', 'client_uuid']);
            $table->unique('client_uuid');
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
