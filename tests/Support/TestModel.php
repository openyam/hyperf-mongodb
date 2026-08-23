<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Tests\Support;

use OpenYam\HyperfMongoDB\Model\Model;
use OpenYam\HyperfMongoDB\Model\SoftDeletes;

final class TestModel extends Model
{
    use SoftDeletes;
    protected ?string $table = 'records';
    /** @var array<mixed> */
    protected array $fillable = ['name', 'age', 'active', 'created_at'];
    /** @var array<mixed> */
    protected array $casts = ['age' => 'int', 'active' => 'bool', 'created_at' => 'datetime'];
}
