<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model\Relations;

use OpenYam\HyperfMongoDB\Model\Model;

class Pivot extends Model
{
    /** @var array<mixed> */
    protected array $guarded = [];

    protected bool $timestamps = false;
}
