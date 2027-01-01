<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('institutions')) {
            Schema::create('institutions', function (Blueprint $table) {
                $table->id();
                $table->ulid('ulid')->unique();
                $table->string('name', 160)->unique();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('institution_groups')) {
            Schema::create('institution_groups', function (Blueprint $table) {
                $table->id();
                $table->ulid('ulid')->unique();
                $table->foreignId('institution_id')->constrained()->restrictOnDelete();
                $table->string('name', 160);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['institution_id', 'name']);
            });
        }
        if (! Schema::hasTable('institution_histories')) {
            Schema::create('institution_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('institution_id')->constrained()->restrictOnDelete();
                $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
                $table->json('actor_snapshot');
                $table->string('action', 50);
                $table->json('before')->nullable();
                $table->json('after');
                $table->timestamp('created_at');
            });
        }
        foreach (['UPDATE', 'DELETE'] as $event) {
            $name = 'institution_histories_deny_'.strtolower($event);
            DB::unprepared("CREATE TRIGGER IF NOT EXISTS `$name` BEFORE $event ON institution_histories FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Business history is append-only'");
        }
        if (! Schema::hasColumn('customers', 'institution_id')) {
            Schema::table('customers', fn (Blueprint $table) => $table->foreignId('institution_id')->nullable()->constrained()->restrictOnDelete());
        }
        if (! Schema::hasColumn('customers', 'institution_group_id')) {
            Schema::table('customers', fn (Blueprint $table) => $table->foreignId('institution_group_id')->nullable()->constrained()->restrictOnDelete());
        }
        if (! Schema::hasColumn('rentals', 'picked_up_by_name')) {
            Schema::table('rentals', fn (Blueprint $table) => $table->string('picked_up_by_name', 160)->nullable());
        }
        if (! Schema::hasColumn('rentals', 'returned_by_name')) {
            Schema::table('rentals', fn (Blueprint $table) => $table->string('returned_by_name', 160)->nullable());
        }
        if (DB::table('information_schema.TABLE_CONSTRAINTS')->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())->where('TABLE_NAME', 'rentals')->where('CONSTRAINT_NAME', 'rentals_valid_amount_v2')->exists()) {
            DB::statement("ALTER TABLE rentals DROP CHECK rentals_valid_amount_v2, ADD CONSTRAINT rentals_valid_amount_v3 CHECK (discount <= subtotal AND total_amount = subtotal - discount AND subtotal <= 1000000000000 AND billable_days BETWEEN 1 AND 366 AND due_date >= pickup_date AND pricing_mode IN ('fixed', 'daily', 'unit') AND paid_amount <= total_amount AND (status <> 'completed' OR paid_amount = total_amount))");
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Instansi dan tarif per barang merupakan data historis. Gunakan migration korektif.');
    }
};
