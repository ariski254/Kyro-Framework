<?php

declare(strict_types=1);

use Core\Database\Blueprint;
use Core\Database\Schema;
use Core\Migration;

class CreateProductsTable extends Migration {
    public function up(): void {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('sku')->unique();
            $table->decimal('price', 12, 2)->default(0);
            $table->integer('stock')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void {
        $this->dropTableIfExists('products');
    }
}
