<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Exception;

class ModelNotFoundException extends MongoException
{
    public function __construct(string $model, mixed $ids = null)
    {
        parent::__construct(sprintf('No query results for model [%s]%s.', $model, $ids === null ? '' : ' ' . json_encode($ids)));
    }
}
