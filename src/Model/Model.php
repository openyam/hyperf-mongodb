<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model;

use ArrayAccess;
use BackedEnum;
use BadMethodCallException;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Hyperf\Collection\Collection as BaseCollection;
use Hyperf\Context\ApplicationContext;
use Hyperf\Context\Context;
use Hyperf\Contract\Arrayable;
use Hyperf\Contract\Jsonable;
use Hyperf\Stringable\Str;

use function Hyperf\Support\class_basename;
use function Hyperf\Support\class_uses_recursive;

use JsonSerializable;
use LogicException;
use MongoDB\BSON\Binary;
use MongoDB\BSON\Decimal128;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use OpenYam\HyperfMongoDB\ChangeStream;
use OpenYam\HyperfMongoDB\Contracts\CastsAttributes;
use OpenYam\HyperfMongoDB\Contracts\Scope;
use OpenYam\HyperfMongoDB\DatabaseManager;
use OpenYam\HyperfMongoDB\Exception\LazyLoadingViolationException;
use OpenYam\HyperfMongoDB\Exception\MassAssignmentException;
use OpenYam\HyperfMongoDB\Exception\MissingAttributeException;
use OpenYam\HyperfMongoDB\Exception\ModelNotFoundException;
use OpenYam\HyperfMongoDB\Exception\MongoException;
use OpenYam\HyperfMongoDB\IndexManager;
use OpenYam\HyperfMongoDB\Model\Events\ModelEvent;
use OpenYam\HyperfMongoDB\Model\Relations\BelongsTo;
use OpenYam\HyperfMongoDB\Model\Relations\BelongsToMany;
use OpenYam\HyperfMongoDB\Model\Relations\EmbedsMany;
use OpenYam\HyperfMongoDB\Model\Relations\EmbedsOne;
use OpenYam\HyperfMongoDB\Model\Relations\HasMany;
use OpenYam\HyperfMongoDB\Model\Relations\HasManyThrough;
use OpenYam\HyperfMongoDB\Model\Relations\HasOne;
use OpenYam\HyperfMongoDB\Model\Relations\HasOneThrough;
use OpenYam\HyperfMongoDB\Model\Relations\MorphMany;
use OpenYam\HyperfMongoDB\Model\Relations\MorphOne;
use OpenYam\HyperfMongoDB\Model\Relations\MorphTo;
use OpenYam\HyperfMongoDB\Model\Relations\MorphToMany;
use OpenYam\HyperfMongoDB\Model\Relations\Relation;
use Psr\EventDispatcher\EventDispatcherInterface;
use ReflectionClass;
use Stringable;
use UnitEnum;

/**
 * @implements Arrayable<string, mixed>
 * @implements ArrayAccess<string, mixed>
 */
abstract class Model implements Arrayable, ArrayAccess, Jsonable, JsonSerializable, Stringable
{
    public const CREATED_AT = 'created_at';

    public const UPDATED_AT = 'updated_at';

    public bool $exists = false;

    public bool $wasRecentlyCreated = false;

    protected ?string $connection = null;

    protected ?string $table = null;

    protected string $primaryKey = '_id';

    protected string $keyType = 'objectId';

    /** @var array<mixed> */
    protected array $fillable = [];

    /** @var array<mixed> */
    protected array $guarded = ['*'];

    /** @var array<mixed> */
    protected array $casts = [];

    /** @var array<mixed> */
    protected array $hidden = [];

    /** @var array<mixed> */
    protected array $visible = [];

    /** @var array<mixed> */
    protected array $appends = [];

    /** @var array<mixed> */
    protected array $indexes = [];

    /** @var array<mixed> */
    protected array $attributes = [];

    /** @var array<mixed> */
    protected array $original = [];

    /** @var array<mixed> */
    protected array $changes = [];

    /** @var array<mixed> */
    protected array $relations = [];

    protected bool $timestamps = true;

    protected int $perPage = 15;

    /** @var array<mixed> */
    private static array $booted = [];

    /** @var array<mixed> */
    private static array $globalScopes = [];

    /** @var array<mixed> */
    private static array $observers = [];

    private static bool $preventLazyLoading = false;

    private static bool $preventSilentlyDiscardingAttributes = true;

    private static bool $preventAccessingMissingAttributes = false;

    /** @var array<mixed> */
    private static array $eventCallbacks = [];

    /**
     * @param array<mixed> $attributes
     */
    public function __construct(array $attributes = [])
    {
        $this->bootIfNotBooted();
        $this->initializeTraits();
        if ($attributes !== []) {
            $this->fill($attributes);
        }
    }

    public function __toString(): string
    {
        return $this->toJson();
    }

    public function __get(string $key): mixed
    {
        return $this->getAttribute($key);
    }

    public function __set(string $key, mixed $value): void
    {
        $this->setAttribute($key, $value);
    }

    public function __isset(string $key): bool
    {
        return $this->getAttribute($key) !== null;
    }

    /**
     * @param array<mixed> $parameters
     */
    public static function __callStatic(string $method, array $parameters): mixed
    {
        return static::query()->{$method}(...$parameters);
    }

    /**
     * @param array<mixed> $parameters
     */
    public function __call(string $method, array $parameters): mixed
    {
        if (method_exists($this, 'scope' . ucfirst($method))) {
            return $this->{'scope' . ucfirst($method)}($this->newQuery(), ...$parameters);
        }

        throw new BadMethodCallException(sprintf('Method [%s::%s] does not exist.', static::class, $method));
    }

    public static function query(): Builder
    {
        return static::makeModelInstance()->newQuery();
    }

    /**
     * @param array<mixed> $attributes
     */
    public static function create(array $attributes = []): static
    {
        $model = static::makeModelInstance($attributes);
        $model->save();

        return $model;
    }

    /**
     * @param array<mixed> $columns
     */
    public static function all(array $columns = ['*']): Collection
    {
        return static::query()->get($columns);
    }

    /**
     * @param array<mixed> $columns
     */
    public static function find(mixed $id, array $columns = ['*']): ?static
    {
        $model = static::query()->find($id, $columns);

        return $model instanceof static ? $model : null;
    }

    /** @param iterable<mixed>|Model|string|int $ids */
    public static function destroy(iterable|Model|string|int $ids): int
    {
        if ($ids instanceof Model) {
            return $ids->delete() ? 1 : 0;
        }
        $ids = is_iterable($ids) ? $ids : [$ids];
        $count = 0;
        foreach (static::query()->whereKey(is_array($ids) ? $ids : iterator_to_array($ids))->get() as $model) {
            $count += $model->delete() ? 1 : 0;
        }

        return $count;
    }

    public static function observe(object|string $observer): void
    {
        self::$observers[static::class][] = is_string($observer) ? ApplicationContext::getContainer()->get($observer) : $observer;
    }

    public static function preventLazyLoading(bool $value = true): void
    {
        self::$preventLazyLoading = $value;
    }

    public static function preventSilentlyDiscardingAttributes(bool $value = true): void
    {
        self::$preventSilentlyDiscardingAttributes = $value;
    }

    public static function preventAccessingMissingAttributes(bool $value = true): void
    {
        self::$preventAccessingMissingAttributes = $value;
    }

    public static function shouldBeStrict(bool $value = true): void
    {
        self::$preventLazyLoading = $value;
        self::$preventSilentlyDiscardingAttributes = $value;
        self::$preventAccessingMissingAttributes = $value;
    }

    public static function unguard(bool $state = true): void
    {
        Context::set('mongo.mass_assignment.unguarded', $state);
    }

    public static function reguard(): void
    {
        Context::destroy('mongo.mass_assignment.unguarded');
    }

    public static function unguarded(callable $callback): mixed
    {
        $previous = Context::get('mongo.mass_assignment.unguarded', false);
        Context::set('mongo.mass_assignment.unguarded', true);

        try {
            return $callback();
        } finally {
            Context::set('mongo.mass_assignment.unguarded', $previous);
        }
    }

    public static function factory(callable $definition): Factory
    {
        return new Factory(static::class, $definition);
    }

    /**
     * @param array<mixed> $pipeline
     * @param array<mixed> $options
     */
    public static function watch(array $pipeline = [], array $options = []): ChangeStream
    {
        return static::query()->watch($pipeline, $options);
    }

    public static function addGlobalScope(callable|Scope|string $scope, ?callable $implementation = null): void
    {
        if (is_string($scope) && $implementation !== null) {
            self::$globalScopes[static::class][$scope] = $implementation;

            return;
        }
        self::$globalScopes[static::class][is_object($scope) ? $scope::class : spl_object_hash((object)$scope)] = $scope;
    }

    public static function withoutEvents(callable $callback): mixed
    {
        $key = 'mongo.events.disabled';
        $previous = Context::get($key, false);
        Context::set($key, true);

        try {
            return $callback();
        } finally {
            Context::set($key, $previous);
        }
    }

    public static function retrieved(callable $callback): void
    {
        self::registerModelEvent('retrieved', $callback);
    }

    public static function saving(callable $callback): void
    {
        self::registerModelEvent('saving', $callback);
    }

    public static function saved(callable $callback): void
    {
        self::registerModelEvent('saved', $callback);
    }

    public static function creating(callable $callback): void
    {
        self::registerModelEvent('creating', $callback);
    }

    public static function created(callable $callback): void
    {
        self::registerModelEvent('created', $callback);
    }

    public static function updating(callable $callback): void
    {
        self::registerModelEvent('updating', $callback);
    }

    public static function updated(callable $callback): void
    {
        self::registerModelEvent('updated', $callback);
    }

    public static function deleting(callable $callback): void
    {
        self::registerModelEvent('deleting', $callback);
    }

    public static function deleted(callable $callback): void
    {
        self::registerModelEvent('deleted', $callback);
    }

    public static function restoring(callable $callback): void
    {
        self::registerModelEvent('restoring', $callback);
    }

    public static function restored(callable $callback): void
    {
        self::registerModelEvent('restored', $callback);
    }

    public static function flushEventListeners(): void
    {
        unset(self::$eventCallbacks[static::class], self::$observers[static::class]);
    }

    public function newQuery(): Builder
    {
        $builder = new Builder($this, $this->manager());

        foreach ($this->getGlobalScopes() as $identifier => $scope) {
            $builder->withGlobalScope((string)$identifier, $scope);
        }

        return $builder;
    }

    /**
     * @param array<mixed> $attributes
     */
    public function newInstance(array $attributes = [], bool $exists = false): static
    {
        $model = static::makeModelInstance();
        $model->connection = $this->connection;
        $model->table = $this->table;
        $model->exists = $exists;
        $model->forceFill($attributes)->syncOriginal();

        return $model;
    }

    /**
     * @param array<mixed> $attributes
     */
    public function newFromBuilder(array $attributes): static
    {
        $model = $this->newInstance($attributes, true);
        $model->fireModelEvent('retrieved');

        return $model;
    }

    /**
     * @param array<mixed> $attributes
     */
    public function fill(array $attributes): static
    {
        foreach ($attributes as $key => $value) {
            if ($this->isFillable((string)$key)) {
                $this->setAttribute((string)$key, $value);

                continue;
            }

            if (self::$preventSilentlyDiscardingAttributes) {
                throw new MassAssignmentException(sprintf('Add [%s] to fillable property on [%s].', $key, static::class));
            }
        }

        return $this;
    }

    /**
     * @param array<mixed> $attributes
     */
    public function forceFill(array $attributes): static
    {
        foreach ($attributes as $key => $value) {
            $this->setAttribute((string)$key, $value);
        }

        return $this;
    }

    public function getAttribute(string $key): mixed
    {
        $method = 'get' . str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $key))) . 'Attribute';
        if (method_exists($this, $method)) {
            return $this->{$method}($this->attributes[$key] ?? null);
        }
        if (array_key_exists($key, $this->attributes)) {
            return $this->castAttribute($key, $this->attributes[$key]);
        }
        if (array_key_exists($key, $this->relations)) {
            return $this->relations[$key];
        }
        if (method_exists($this, $key)) {
            $relation = $this->{$key}();
            if ($relation instanceof Relation) {
                if (self::$preventLazyLoading) {
                    throw new LazyLoadingViolationException(sprintf('Attempted to lazy load [%s] on model [%s].', $key, static::class));
                }

                return $this->relations[$key] = $relation->getResults();
            }
        }

        if (self::$preventAccessingMissingAttributes) {
            throw new MissingAttributeException(sprintf('The attribute [%s] does not exist on model [%s].', $key, static::class));
        }

        return null;
    }

    public function setAttribute(string $key, mixed $value): static
    {
        $method = 'set' . str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $key))) . 'Attribute';
        if (method_exists($this, $method)) {
            $this->{$method}($value);

            return $this;
        }
        $this->attributes[$key] = $this->prepareForStorage($key, $value);

        return $this;
    }

    /**
     * @param array<mixed> $options
     */
    public function save(array $options = []): bool
    {
        if (! $this->fireModelEvent('saving')) {
            return false;
        }
        $this->updateTimestamps();
        $collection = $this->manager()->collection($this->getTable(), $this->getConnectionName());

        if (! $this->exists) {
            if (! $this->fireModelEvent('creating')) {
                return false;
            }
            $result = $collection->insertOne($this->attributes, $options);
            if (! $result->isAcknowledged()) {
                throw new MongoException(sprintf('Insert for model [%s] was not acknowledged.', static::class));
            }
            if (! isset($this->attributes[$this->primaryKey]) && $result->getInsertedId() !== null) {
                $this->attributes[$this->primaryKey] = $result->getInsertedId();
            }
            $this->exists = true;
            $this->wasRecentlyCreated = true;
            $this->syncChanges();
            $this->syncOriginal();
            $this->fireModelEvent('created');
        } else {
            if (! $this->fireModelEvent('updating')) {
                return false;
            }
            $dirty = $this->getDirty();
            if ($dirty !== []) {
                $result = $collection->updateOne([$this->primaryKey => $this->getRawOriginal($this->primaryKey)], ['$set' => $dirty], $options);
                if (! $result->isAcknowledged()) {
                    throw new MongoException(sprintf('Update for model [%s] was not acknowledged.', static::class));
                }
                if ($result->getMatchedCount() === 0) {
                    throw new ModelNotFoundException(static::class, $this->getRawOriginal($this->primaryKey));
                }
            }
            $this->changes = $dirty;
            $this->syncOriginal();
            $this->fireModelEvent('updated');
        }
        $this->fireModelEvent('saved');

        return true;
    }

    /**
     * @param array<mixed> $options
     */
    public function saveOrFail(array $options = []): bool
    {
        return $this->save($options);
    }

    /**
     * @param array<mixed> $options
     */
    public function saveQuietly(array $options = []): bool
    {
        return self::withoutEvents(fn () => $this->save($options));
    }

    public function delete(): bool
    {
        if (! $this->exists || ! $this->fireModelEvent('deleting')) {
            return false;
        }
        $result = $this->manager()->collection($this->getTable(), $this->getConnectionName())
            ->deleteOne([$this->primaryKey => $this->getRawOriginal($this->primaryKey)]);
        if (! $result->isAcknowledged()) {
            throw new MongoException(sprintf('Delete for model [%s] was not acknowledged.', static::class));
        }
        if ($result->getDeletedCount() === 0) {
            throw new ModelNotFoundException(static::class, $this->getRawOriginal($this->primaryKey));
        }
        $this->exists = false;
        $this->fireModelEvent('deleted');

        return true;
    }

    public function deleteQuietly(): bool
    {
        return self::withoutEvents(fn () => $this->delete());
    }

    public function forceDelete(): bool
    {
        return $this->delete();
    }

    /**
     * @param array<mixed> $extra
     */
    public function increment(string $field, float|int $amount = 1, array $extra = []): int
    {
        $modified = static::query()->whereKey($this->getRawKey())->increment($field, $amount, $extra);
        if ($modified > 0) {
            $this->refresh();
        }

        return $modified;
    }

    /**
     * @param array<mixed> $extra
     */
    public function decrement(string $field, float|int $amount = 1, array $extra = []): int
    {
        return $this->increment($field, -$amount, $extra);
    }

    public function push(string $field, mixed $value): int
    {
        $modified = static::query()->whereKey($this->getRawKey())->push($field, $value);
        if ($modified > 0) {
            $this->refresh();
        }

        return $modified;
    }

    public function pull(string $field, mixed $value): int
    {
        $modified = static::query()->whereKey($this->getRawKey())->pull($field, $value);
        if ($modified > 0) {
            $this->refresh();
        }

        return $modified;
    }

    /**
     * @param array<mixed> $with
     */
    public function fresh(array|string $with = []): ?static
    {
        if (! $this->exists) {
            return null;
        }
        $query = static::query();
        if ($with !== []) {
            $query->with($with);
        }

        $model = $query->find($this->getKey());

        return $model instanceof static ? $model : null;
    }

    public function refresh(): static
    {
        $fresh = $this->fresh();
        if ($fresh === null) {
            throw new LogicException('Cannot refresh a model that no longer exists.');
        }
        $this->attributes = $fresh->attributes;
        $this->relations = $fresh->relations;
        $this->syncOriginal();

        return $this;
    }

    /**
     * @param array<mixed> $relations
     */
    public function load(array|string $relations): static
    {
        (new Collection([$this]))->load($relations);

        return $this;
    }

    /**
     * @param array<mixed> $relations
     */
    public function loadMissing(array|string $relations): static
    {
        (new Collection([$this]))->loadMissing($relations);

        return $this;
    }

    /**
     * @param array<mixed> $except
     */
    public function replicate(array $except = []): static
    {
        $except = array_merge([$this->primaryKey, static::CREATED_AT, static::UPDATED_AT], $except);

        return $this->newInstance(array_diff_key($this->attributes, array_flip($except)));
    }

    public function touch(): bool
    {
        if (! $this->timestamps || static::UPDATED_AT === null) {
            return false;
        }
        $this->setAttribute(static::UPDATED_AT, new UTCDateTime());

        return $this->save();
    }

    public function usesTimestamps(): bool
    {
        return $this->timestamps;
    }

    public function freshTimestamp(): UTCDateTime
    {
        return new UTCDateTime();
    }

    public function getKey(): mixed
    {
        return $this->getAttribute($this->primaryKey);
    }

    public function getRawKey(): mixed
    {
        return $this->attributes[$this->primaryKey] ?? null;
    }

    public function getKeyName(): string
    {
        return $this->primaryKey;
    }

    public function getKeyType(): string
    {
        return $this->keyType;
    }

    public function getPerPage(): int
    {
        return $this->perPage;
    }

    public function setPerPage(int $perPage): static
    {
        $this->perPage = max(1, $perPage);

        return $this;
    }

    public function getRouteKeyName(): string
    {
        return $this->primaryKey;
    }

    public function getRouteKey(): mixed
    {
        return $this->getAttribute($this->getRouteKeyName());
    }

    public function resolveRouteBinding(mixed $value, ?string $field = null): ?static
    {
        /** @var null|static $model */
        $model = static::query()->where($field ?: $this->getRouteKeyName(), $value)->first();

        return $model;
    }

    public function resolveSoftDeletableRouteBinding(mixed $value, ?string $field = null): ?static
    {
        /** @var null|static $model */
        $model = static::query()->withTrashed()->where($field ?: $this->getRouteKeyName(), $value)->first();

        return $model;
    }

    public function qualifyKey(mixed $key): mixed
    {
        if ($this->keyType === 'objectId' && is_string($key) && preg_match('/^[a-f0-9]{24}$/i', $key)) {
            return new ObjectId($key);
        }

        return $key;
    }

    public function getTable(): string
    {
        return $this->table ?? Str::snake(Str::pluralStudly(class_basename(static::class)));
    }

    public function getConnectionName(): ?string
    {
        return $this->connection;
    }

    public function setTable(string $table): static
    {
        $this->table = $table;

        return $this;
    }

    public function setConnection(?string $connection): static
    {
        $this->connection = $connection;

        return $this;
    }

    /**
     * @return array<mixed>
     */
    public function getIndexes(): array
    {
        return $this->indexes;
    }

    /**
     * @return array<mixed>
     */
    public function syncIndexes(): array
    {
        $manager = ApplicationContext::getContainer()->get(IndexManager::class);

        return $manager->sync($this->getTable(), $this->indexes, $this->getConnectionName());
    }

    /**
     * @return array<mixed>
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * @return array<mixed>
     */
    public function getCasts(): array
    {
        return $this->casts;
    }

    public function getOriginal(?string $key = null): mixed
    {
        return $key === null ? $this->original : $this->castAttribute($key, $this->original[$key] ?? null);
    }

    public function getRawOriginal(?string $key = null): mixed
    {
        return $key === null ? $this->original : ($this->original[$key] ?? null);
    }

    /**
     * @return array<mixed>
     */
    public function getDirty(): array
    {
        return array_filter($this->attributes, fn ($value, $key) => ! array_key_exists($key, $this->original) || $value != $this->original[$key], ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param array<mixed> $attributes
     */
    public function isDirty(array|string|null $attributes = null): bool
    {
        $dirty = $this->getDirty();
        if ($attributes === null) {
            return $dirty !== [];
        }

        return array_intersect((array)$attributes, array_keys($dirty)) !== [];
    }

    /**
     * @param array<mixed> $attributes
     */
    public function isClean(array|string|null $attributes = null): bool
    {
        return ! $this->isDirty($attributes);
    }

    /**
     * @param array<mixed> $attributes
     */
    public function wasChanged(array|string|null $attributes = null): bool
    {
        if ($attributes === null) {
            return $this->changes !== [];
        }

        return array_intersect((array)$attributes, array_keys($this->changes)) !== [];
    }

    /**
     * @param array<mixed> $casts
     */
    public function mergeCasts(array $casts): static
    {
        $this->casts = array_merge($this->casts, $casts);

        return $this;
    }

    public function usesSoftDeletes(): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive(static::class), true);
    }

    /**
     * @return array<mixed>
     */
    public function getChanges(): array
    {
        return $this->changes;
    }

    public function syncOriginal(): static
    {
        $this->original = $this->attributes;

        return $this;
    }

    public function setRelation(string $name, mixed $value): static
    {
        $this->relations[$name] = $value;

        return $this;
    }

    public function getRelation(string $name): mixed
    {
        return $this->relations[$name] ?? null;
    }

    /**
     * @return array<mixed>
     */
    public function getRelations(): array
    {
        return $this->relations;
    }

    public function relationLoaded(string $name): bool
    {
        return array_key_exists($name, $this->relations);
    }

    public function unsetRelation(string $name): static
    {
        unset($this->relations[$name]);

        return $this;
    }

    /**
     * @param array<mixed> $attributes
     */
    public function makeHidden(array|string $attributes): static
    {
        $this->hidden = array_values(array_unique(array_merge($this->hidden, (array)$attributes)));

        return $this;
    }

    /**
     * @param array<mixed> $attributes
     */
    public function makeVisible(array|string $attributes): static
    {
        $this->visible = array_values(array_unique(array_merge($this->visible, (array)$attributes)));

        return $this;
    }

    /**
     * @param array<mixed> $attributes
     */
    public function append(array|string $attributes): static
    {
        $this->appends = array_values(array_unique(array_merge($this->appends, (array)$attributes)));

        return $this;
    }

    /**
     * @return array<mixed>
     */
    public function toArray(): array
    {
        $data = [];

        foreach ($this->attributes as $key => $_value) {
            if (($this->visible !== [] && ! in_array($key, $this->visible, true)) || in_array($key, $this->hidden, true)) {
                continue;
            }
            $data[$key] = $this->serializeValue($this->getAttribute($key));
        }

        foreach ($this->appends as $key) {
            $data[$key] = $this->serializeValue($this->getAttribute($key));
        }

        foreach ($this->relations as $key => $value) {
            if (! in_array($key, $this->hidden, true)) {
                $data[$key] = $this->serializeValue($value);
            }
        }

        return $data;
    }

    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    public function toJson(int $options = 0): string
    {
        return (string)json_encode($this->jsonSerialize(), JSON_THROW_ON_ERROR | $options);
    }

    public function offsetExists(mixed $offset): bool
    {
        return $this->__isset((string)$offset);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->getAttribute((string)$offset);
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->setAttribute((string)$offset, $value);
    }

    public function offsetUnset(mixed $offset): void
    {
        unset($this->attributes[(string)$offset]);
    }

    public function hasOne(string $related, ?string $foreignKey = null, ?string $localKey = null): HasOne
    {
        $instance = new $related();

        return new HasOne($instance->newQuery(), $this, $foreignKey ?: $this->getForeignKey(), $localKey ?: $this->primaryKey);
    }

    public function hasMany(string $related, ?string $foreignKey = null, ?string $localKey = null): HasMany
    {
        $instance = new $related();

        return new HasMany($instance->newQuery(), $this, $foreignKey ?: $this->getForeignKey(), $localKey ?: $this->primaryKey);
    }

    public function belongsTo(string $related, ?string $foreignKey = null, ?string $ownerKey = null): BelongsTo
    {
        $instance = new $related();
        $foreignKey ??= Str::snake(class_basename($related)) . '_id';

        return new BelongsTo($instance->newQuery(), $this, $foreignKey, $ownerKey ?: $instance->getKeyName());
    }

    public function embedsOne(string $related, string $field): EmbedsOne
    {
        return new EmbedsOne(new $related(), $this, $field);
    }

    public function embedsMany(string $related, string $field): EmbedsMany
    {
        return new EmbedsMany(new $related(), $this, $field);
    }

    public function belongsToMany(
        string $related,
        ?string $pivotCollection = null,
        ?string $foreignPivotKey = null,
        ?string $relatedPivotKey = null,
    ): BelongsToMany {
        $instance = new $related();
        if (! $instance instanceof Model) {
            throw new LogicException(sprintf('Related class [%s] must extend %s.', $related, Model::class));
        }
        $names = [$this->getTable(), $instance->getTable()];
        sort($names, SORT_STRING);

        return new BelongsToMany(
            $instance->newQuery(),
            $this,
            $pivotCollection ?: implode('_', $names),
            $foreignPivotKey ?: $this->getForeignKey(),
            $relatedPivotKey ?: $instance->getForeignKey(),
        );
    }

    public function hasManyThrough(
        string $related,
        string $through,
        ?string $firstKey = null,
        ?string $secondKey = null,
        ?string $localKey = null,
        ?string $secondLocalKey = null,
    ): HasManyThrough {
        return new HasManyThrough(
            new $related(),
            new $through(),
            $this,
            $firstKey,
            $secondKey,
            $localKey,
            $secondLocalKey,
        );
    }

    public function hasOneThrough(
        string $related,
        string $through,
        ?string $firstKey = null,
        ?string $secondKey = null,
        ?string $localKey = null,
        ?string $secondLocalKey = null,
    ): HasOneThrough {
        return new HasOneThrough(
            new $related(),
            new $through(),
            $this,
            $firstKey,
            $secondKey,
            $localKey,
            $secondLocalKey,
        );
    }

    public function morphOne(string $related, string $name): MorphOne
    {
        $instance = new $related();

        return new MorphOne($instance->newQuery(), $this, $name . '_id', $this->primaryKey, $name . '_type', static::class);
    }

    public function morphMany(string $related, string $name): MorphMany
    {
        $instance = new $related();

        return new MorphMany($instance->newQuery(), $this, $name . '_id', $this->primaryKey, $name . '_type', static::class);
    }

    public function morphTo(string $name): MorphTo
    {
        return new MorphTo($this, $name . '_type', $name . '_id');
    }

    public function morphToMany(
        string $related,
        string $name,
        ?string $pivotCollection = null,
        ?string $foreignPivotKey = null,
        ?string $relatedPivotKey = null,
    ): MorphToMany {
        $instance = new $related();

        return new MorphToMany(
            $instance->newQuery(),
            $this,
            $pivotCollection ?: $name . '_relations',
            $foreignPivotKey ?: $name . '_id',
            $relatedPivotKey ?: $instance->getForeignKey(),
            $name . '_type',
            static::class,
        );
    }

    public function morphedByMany(
        string $related,
        string $name,
        ?string $pivotCollection = null,
        ?string $foreignPivotKey = null,
        ?string $relatedPivotKey = null,
    ): MorphToMany {
        $instance = new $related();

        return new MorphToMany(
            $instance->newQuery(),
            $this,
            $pivotCollection ?: $name . '_relations',
            $foreignPivotKey ?: $this->getForeignKey(),
            $relatedPivotKey ?: $name . '_id',
            $name . '_type',
            $related,
        );
    }

    public function getForeignKey(): string
    {
        return Str::snake(class_basename(static::class)) . '_id';
    }

    /**
     * @return array<mixed>
     */
    public function getGlobalScopes(): array
    {
        return self::$globalScopes[static::class] ?? [];
    }

    protected function manager(): DatabaseManager
    {
        return ApplicationContext::getContainer()->get(DatabaseManager::class);
    }

    /**
     * @param array<mixed> $attributes
     */
    protected static function makeModelInstance(array $attributes = []): static
    {
        /** @var static $model */
        $model = (new ReflectionClass(static::class))->newInstance($attributes);

        return $model;
    }

    protected function fireModelEvent(string $event): bool
    {
        if (Context::get('mongo.events.disabled', false)) {
            return true;
        }

        foreach (self::$eventCallbacks[static::class][$event] ?? [] as $callback) {
            if ($callback($this) === false) {
                return false;
            }
        }
        foreach (self::$observers[static::class] ?? [] as $observer) {
            if (method_exists($observer, $event) && $observer->{$event}($this) === false) {
                return false;
            }
        }
        if (! ApplicationContext::hasContainer()) {
            return true;
        }
        $container = ApplicationContext::getContainer();
        if ($container->has(EventDispatcherInterface::class)) {
            $dispatched = $container->get(EventDispatcherInterface::class)->dispatch(new ModelEvent($this, $event));

            return ! ($dispatched instanceof ModelEvent && $dispatched->isPropagationStopped());
        }

        return true;
    }

    private function isFillable(string $key): bool
    {
        if (Context::get('mongo.mass_assignment.unguarded', false)) {
            return true;
        }
        if (in_array($key, $this->fillable, true)) {
            return true;
        }
        if ($this->fillable !== [] || in_array('*', $this->guarded, true)) {
            return false;
        }

        return ! in_array($key, $this->guarded, true);
    }

    private static function registerModelEvent(string $event, callable $callback): void
    {
        self::$eventCallbacks[static::class][$event][] = $callback;
    }

    private function castAttribute(string $key, mixed $value): mixed
    {
        $cast = $this->casts[$key] ?? null;
        if ($cast === null || $value === null) {
            return $value;
        }
        [$castType, $arguments] = $this->parseCast($cast);
        if (class_exists($castType) && is_subclass_of($castType, CastsAttributes::class)) {
            return (new $castType(...$arguments))->get($this, $key, $value, $this->attributes);
        }
        if (enum_exists($castType)) {
            return is_subclass_of($castType, BackedEnum::class) ? $castType::from($value) : constant($castType . '::' . $value);
        }

        return match ($castType) {
            'int', 'integer' => (int)$value,
            'float', 'double', 'real' => (float)$value,
            'decimal' => number_format((float)$value, (int)($arguments[0] ?? 2), '.', ''),
            'string' => (string)$value,
            'bool', 'boolean' => (bool)$value,
            'array', 'json' => (array)$value,
            'collection' => new BaseCollection((array)$value),
            'object' => (object)$value,
            'datetime' => $value instanceof UTCDateTime ? Carbon::instance($value->toDateTime()) : Carbon::parse($value),
            'immutable_datetime' => $value instanceof UTCDateTime ? CarbonImmutable::instance($value->toDateTime()) : CarbonImmutable::parse($value),
            default => $value,
        };
    }

    private function prepareForStorage(string $key, mixed $value): mixed
    {
        $cast = $this->casts[$key] ?? null;
        [$castType, $arguments] = $this->parseCast($cast);
        if ($castType !== null && class_exists($castType) && is_subclass_of($castType, CastsAttributes::class)) {
            return (new $castType(...$arguments))->set($this, $key, $value, $this->attributes);
        }
        if ($value instanceof UnitEnum) {
            return $value instanceof BackedEnum ? $value->value : $value->name;
        }
        if (in_array($castType, ['datetime', 'immutable_datetime'], true) && $value !== null) {
            return $value instanceof UTCDateTime ? $value : new UTCDateTime(Carbon::parse($value));
        }
        if ($key === $this->primaryKey) {
            return $this->qualifyKey($value);
        }

        return $value;
    }

    /**
     * @return array<mixed>
     */
    private function parseCast(?string $cast): array
    {
        if ($cast === null) {
            return [null, []];
        }
        [$type, $parameters] = array_pad(explode(':', $cast, 2), 2, null);

        return [$type, $parameters === null || $parameters === '' ? [] : explode(',', $parameters)];
    }

    private function serializeValue(mixed $value): mixed
    {
        if ($value instanceof ObjectId || $value instanceof Decimal128) {
            return (string)$value;
        }
        if ($value instanceof UTCDateTime) {
            return Carbon::instance($value->toDateTime())->toISOString();
        }
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->toISOString();
        }
        if ($value instanceof Binary) {
            return base64_encode($value->getData());
        }
        if ($value instanceof Arrayable) {
            return $value->toArray();
        }
        if ($value instanceof JsonSerializable) {
            return $value->jsonSerialize();
        }
        if (is_array($value)) {
            return array_map(fn ($item) => $this->serializeValue($item), $value);
        }

        return $value;
    }

    private function updateTimestamps(): void
    {
        if (! $this->timestamps) {
            return;
        }
        $now = new UTCDateTime();
        if (static::UPDATED_AT !== null) {
            $this->attributes[static::UPDATED_AT] = $now;
        }
        if (static::CREATED_AT !== null && ! $this->exists && ! isset($this->attributes[static::CREATED_AT])) {
            $this->attributes[static::CREATED_AT] = $now;
        }
    }

    private function syncChanges(): void
    {
        $this->changes = $this->getDirty();
    }

    private function bootIfNotBooted(): void
    {
        if (isset(self::$booted[static::class])) {
            return;
        }
        self::$booted[static::class] = true;
        $this->fireModelEvent('booting');

        foreach (class_uses_recursive(static::class) as $trait) {
            $method = 'boot' . class_basename($trait);
            if (method_exists(static::class, $method)) {
                forward_static_call([static::class, $method]);
            }
        }
        $this->fireModelEvent('booted');
    }

    private function initializeTraits(): void
    {
        foreach (class_uses_recursive(static::class) as $trait) {
            $method = 'initialize' . class_basename($trait);
            if (method_exists($this, $method)) {
                $this->{$method}();
            }
        }
    }
}
