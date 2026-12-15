<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // This is a fresh project. Never silently discard existing accounts' email addresses.
        if (DB::table('users')->exists()) {
            throw new RuntimeException('Existing users found. Plan an account migration before enabling username-only authentication.');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('email', 'username');
            $table->dropColumn('email_verified_at');
        });
    }

    public function down(): void
    {
        if (DB::table('users')->exists()) {
            throw new RuntimeException('Existing username accounts found. A manual account migration is required before rollback.');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('username', 'email');
            $table->timestamp('email_verified_at')->nullable();
        });
    }
};
