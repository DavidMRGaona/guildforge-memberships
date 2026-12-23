<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether several people use the address of a record (memberships#139), so whoever proves it is theirs
 * is not taken for this member. Every record starts without it: those that share an address today are
 * still told apart by being several, and the ones left are marked when one of them leaves it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships_members', function (Blueprint $table): void {
            $table->boolean('email_is_shared')->default(false)->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('memberships_members', function (Blueprint $table): void {
            $table->dropColumn('email_is_shared');
        });
    }
};
