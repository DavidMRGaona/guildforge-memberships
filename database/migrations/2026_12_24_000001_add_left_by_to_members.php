<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The day by which a member had left already, while the day they did is not known (memberships#117):
 * `left_on` holds then the latest it may have been, for the retention period. Null when `left_on` is the
 * day itself, as in every row that exists: which of those were worked out before this cannot be told.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships_members', function (Blueprint $table): void {
            $table->date('left_by')->nullable()->after('left_on');
        });
    }

    public function down(): void
    {
        Schema::table('memberships_members', function (Blueprint $table): void {
            $table->dropColumn('left_by');
        });
    }
};
