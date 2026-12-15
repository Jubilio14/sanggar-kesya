<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->ulid('ulid')->nullable()->unique();
            $table->boolean('is_superadmin')->default(false);
            $table->boolean('is_active')->default(true);
        });

        Schema::create('user_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 50);
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->timestamp('created_at');
            $table->index(['user_id', 'created_at']);
        });

        DB::table('users')->chunkById(100, function ($users) {
            foreach ($users as $user) {
                $ulid = (string) Str::ulid();
                DB::table('users')->where('id', $user->id)->update(['ulid' => $ulid]);
                DB::table('user_histories')->insert([
                    'user_id' => $user->id,
                    'actor_id' => null,
                    'action' => 'foundation_initialized',
                    'before' => null,
                    'after' => json_encode([
                        'ulid' => $ulid,
                        'name' => $user->name,
                        'username' => $user->username,
                        'is_superadmin' => false,
                        'is_active' => true,
                    ], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $table->ulid('ulid')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('user_histories')->exists()) {
            throw new RuntimeException('User history exists. Preserve it before rolling back the user foundation.');
        }

        Schema::dropIfExists('user_histories');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['ulid']);
            $table->dropColumn(['ulid', 'is_superadmin', 'is_active']);
        });
    }
};
