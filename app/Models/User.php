<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

class User extends Model {
    protected ?string $table = 'users';

    protected array $fillable = [
        'name',
        'email',
        'password',
        'role',
    ];

    protected array $guarded = [
        'id',
    ];

    protected array $hidden = [
        'password',
    ];
}
