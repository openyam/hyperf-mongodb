<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model;

use MongoDB\BSON\UTCDateTime;

trait SoftDeletes
{
    public static function bootSoftDeletes(): void
    {
        static::addGlobalScope('softDeletes', fn (Builder $builder) => $builder->whereNull('deleted_at'));
    }

    public function delete(): bool
    {
        if (! $this->exists || ! $this->fireModelEvent('deleting')) {
            return false;
        }
        $this->setAttribute('deleted_at', new UTCDateTime());
        $result = $this->save();
        $this->fireModelEvent('deleted');

        return $result;
    }

    public function forceDelete(): bool
    {
        return parent::delete();
    }

    public function restore(): bool
    {
        if (! $this->fireModelEvent('restoring')) {
            return false;
        }
        $this->setAttribute('deleted_at', null);
        $result = $this->save();
        $this->fireModelEvent('restored');

        return $result;
    }

    public function trashed(): bool
    {
        return $this->getAttribute('deleted_at') !== null;
    }
}
