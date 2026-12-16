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
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('payment_method_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_method_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->json('actor_snapshot')->nullable();
            $table->string('action', 50);
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at');
            $table->index(['payment_method_id', 'created_at']);
        });
        DB::transaction(function () {
            foreach (['cash' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS'] as $code => $name) {
                $data = ['ulid' => (string) Str::ulid(), 'code' => $code, 'name' => $name, 'is_active' => true];
                $id = DB::table('payment_methods')->insertGetId([...$data, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('payment_method_histories')->insert([
                    'payment_method_id' => $id, 'actor_id' => null, 'actor_snapshot' => null,
                    'action' => 'created', 'before' => null, 'after' => json_encode($data, JSON_THROW_ON_ERROR),
                    'reason' => 'Metode pembayaran bawaan sistem.', 'created_at' => now(),
                ]);
            }
        });
        Schema::create('rentals', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->json('customer_snapshot');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->uuid('request_id');
            $table->char('request_hash', 64);
            $table->date('pickup_date');
            $table->date('due_date');
            $table->string('pricing_mode', 20);
            $table->unsignedSmallInteger('billable_days');
            $table->string('status', 30)->default('active');
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('discount')->default(0);
            $table->string('discount_reason', 500)->nullable();
            $table->unsignedBigInteger('total_amount');
            $table->foreignId('payment_method_id')->nullable()->constrained()->restrictOnDelete();
            $table->json('payment_method_snapshot')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['created_by', 'request_id']);
            $table->index(['status', 'due_date']);
        });
        DB::statement("ALTER TABLE rentals ADD CONSTRAINT rentals_valid_amount CHECK (discount <= subtotal AND total_amount = subtotal - discount AND subtotal <= 1000000000000 AND billable_days BETWEEN 1 AND 366 AND due_date >= pickup_date AND pricing_mode IN ('fixed', 'daily') AND (total_amount = 0 OR (paid_at IS NOT NULL)))");
        Schema::create('rental_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->json('product_snapshot');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('line_total');
            $table->timestamps();
            $table->unique(['rental_id', 'product_id']);
        });
        DB::statement('ALTER TABLE rental_items ADD CONSTRAINT rental_items_valid_amount CHECK (quantity BETWEEN 1 AND 1000000 AND unit_price <= 1000000000 AND line_total <= 1000000000000)');
        Schema::create('rental_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->json('actor_snapshot');
            $table->string('action', 50);
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at');
            $table->index(['rental_id', 'created_at']);
        });
        Schema::table('product_histories', function (Blueprint $table) {
            $table->foreignId('rental_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Payment methods have initial audit entries even before the first rental.
        throw new RuntimeException('Rental foundation memiliki audit history. Gunakan migration korektif, bukan rollback destruktif.');
    }
};
