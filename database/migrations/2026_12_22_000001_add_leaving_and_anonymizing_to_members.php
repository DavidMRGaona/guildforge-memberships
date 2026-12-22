<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The day a member left (memberships#122), from which the retention period of former members counts,
 * and the instant their record was anonymized once it ended. Whether a record is blocked comes from
 * its status, never from these: the ones that left before this have no day, and stay blocked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships_members', function (Blueprint $table): void {
            $table->date('left_on')->nullable()->after('joined_at');
            $table->timestamp('anonymized_at')->nullable()->after('left_on');
            $table->index('left_on');
        });
    }

    public function down(): void
    {
        Schema::table('memberships_members', function (Blueprint $table): void {
            $table->dropIndex(['left_on']);
            $table->dropColumn(['left_on', 'anonymized_at']);
        });
    }
};
