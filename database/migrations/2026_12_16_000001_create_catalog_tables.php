<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name', 120)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->unsignedBigInteger('rental_price');
            $table->unsignedInteger('total_quantity')->default(0);
            $table->unsignedInteger('rented_quantity')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['category_id', 'name']);
            $table->index(['is_active', 'category_id']);
        });
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_valid_stock CHECK (total_quantity >= rented_quantity AND total_quantity <= 1000000)');
        foreach (['category' => 'categories', 'product' => 'products'] as $entity => $tableName) {
            Schema::create($entity.'_histories', function (Blueprint $table) use ($entity, $tableName) {
                $table->id();
                $table->foreignId($entity.'_id')->constrained($tableName)->restrictOnDelete();
                $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
                $table->string('action', 50);
                $table->json('before')->nullable();
                $table->json('after')->nullable();
                $table->string('reason', 500)->nullable();
                $table->timestamp('created_at');
                $table->index([$entity.'_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        if (DB::table('product_histories')->exists() || DB::table('category_histories')->exists()) {
            throw new RuntimeException('Catalog history exists. Preserve the data before rollback.');
        }
        Schema::dropIfExists('product_histories');
        Schema::dropIfExists('category_histories');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
    }
};
