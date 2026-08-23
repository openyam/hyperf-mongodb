<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Exception;

class RelationNotFoundException extends MongoException
{
    public function __construct(string $model, string $relation)
    {
        parent::__construct(sprintf('Call to undefined relationship [%s] on model [%s].', $relation, $model));
    }
}
