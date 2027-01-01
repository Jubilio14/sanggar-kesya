<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('session_activity_logs')) {
            Schema::create('session_activity_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
                $table->json('actor_snapshot');
                $table->string('action', 20);
                $table->timestamp('created_at');
                $table->index(['created_at', 'id']);
                $table->index(['actor_id', 'created_at']);
            });
        }
        foreach (['UPDATE', 'DELETE'] as $event) {
            $name = 'session_activity_logs_deny_'.strtolower($event);
            DB::unprepared("CREATE TRIGGER IF NOT EXISTS `$name` BEFORE $event ON session_activity_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Session activity is append-only'");
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Session activity is audit data. Use a reviewed corrective migration.');
    }
};
