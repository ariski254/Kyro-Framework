<?php

declare(strict_types=1);

use Core\Database\Blueprint;
use Core\Database\Schema;
use Core\Migration;

class CreateUsersTable extends Migration {
    public function up(): void {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('member');
            $table->timestamps();
        });
    }

    public function down(): void {
        $this->dropTableIfExists('users');
    }
}
