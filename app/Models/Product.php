<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

class Product extends Model {
    protected ?string $table = 'products';

    protected array $fillable = [
        'name',
        'sku',
        'price',
        'stock',
    ];

    protected array $guarded = [
        'id',
    ];

    protected array $casts = [
        'price' => 'float',
        'stock' => 'int',
    ];
}
