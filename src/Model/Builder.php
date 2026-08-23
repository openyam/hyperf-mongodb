<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model;

use BadMethodCallException;
use Closure;
use Hyperf\Collection\LazyCollection;

use function Hyperf\Config\config;

use Hyperf\Macroable\Macroable;
use Hyperf\Paginator\Cursor as PageCursor;
use Hyperf\Paginator\CursorPaginator;
use Hyperf\Paginator\LengthAwarePaginator;
use Hyperf\Paginator\Paginator;
use InvalidArgumentException;
use LogicException;
use MongoDB\BSON\Regex;
use OpenYam\HyperfMongoDB\ChangeStream;
use OpenYam\HyperfMongoDB\Collection as MongoCollection;
use OpenYam\HyperfMongoDB\Contracts\Scope;
use OpenYam\HyperfMongoDB\Cursor;
use OpenYam\HyperfMongoDB\DatabaseManager;
use OpenYam\HyperfMongoDB\Exception\ModelNotFoundException;
use OpenYam\HyperfMongoDB\Exception\MongoException;
use OpenYam\HyperfMongoDB\Exception\UnsafeWriteException;
use OpenYam\HyperfMongoDB\Result\BulkWriteResult;
use Throwable;
use Traversable;

class Builder
{
    use Macroable;

    /** @var array<mixed> */
    private array $clauses = [];

    /** @var array<mixed> */
    private array $options = [];

    /** @var array<mixed> */
    private array $eagerLoads = [];

    /** @var array<mixed> */
    private array $relationAggregates = [];

    /** @var array<mixed> */
    private array $scopes = [];

    /** @var array<mixed> */
    private array $removedScopes = [];

    private bool $scopesApplied = false;

    private bool $allowEmptyFilter = false;

    public function __construct(private Model $model, private DatabaseManager $manager)
    {
    }

    public function __clone()
    {
        $this->model = clone $this->model;
    }

    /**
     * @param array<mixed> $parameters
     */
    public function __call(string $method, array $parameters): mixed
    {
        $scope = 'scope' . ucfirst($method);
        if (method_exists($this->model, $scope)) {
            return $this->model->{$scope}($this, ...$parameters) ?? $this;
        }

        throw new BadMethodCallException(sprintf('Method [%s] does not exist on Builder.', $method));
    }

    public function getModel(): Model
    {
        return $this->model;
    }

    public function when(mixed $value, callable $callback, ?callable $default = null): mixed
    {
        if ($value) {
            return $callback($this, $value) ?? $this;
        }

        return $default ? ($default($this, $value) ?? $this) : $this;
    }

    public function unless(mixed $value, callable $callback, ?callable $default = null): mixed
    {
        if (! $value) {
            return $callback($this, $value) ?? $this;
        }

        return $default ? ($default($this, $value) ?? $this) : $this;
    }

    public function tap(callable $callback): static
    {
        $callback($this);

        return $this;
    }

    public function clone(): static
    {
        return clone $this;
    }

    /**
     * @param array<mixed> $field
     */
    public function where(array|Closure|string $field, mixed $operator = null, mixed $value = null, string $boolean = 'and'): static
    {
        if ($field instanceof Closure) {
            $nested = new self($this->model, $this->manager);
            $field($nested);
            $this->clauses[] = [$boolean, $nested->compileFilter(false)];

            return $this;
        }
        if (is_array($field)) {
            foreach ($field as $key => $item) {
                is_int($key) && is_array($item) ? $this->where(...$item) : $this->where((string)$key, '=', $item);
            }

            return $this;
        }
        if (func_num_args() < 3) {
            [$value, $operator] = [$operator, '='];
        }
        $operator = strtolower((string)$operator);
        $value = $field === $this->model->getKeyName() ? $this->model->qualifyKey($value) : $value;
        $condition = $this->operatorCondition($field, $operator, $value);
        $this->clauses[] = [$boolean, $condition];

        return $this;
    }

    /**
     * @param array<mixed> $field
     */
    public function orWhere(array|Closure|string $field, mixed $operator = null, mixed $value = null): static
    {
        if (func_num_args() < 3) {
            if ($field instanceof Closure) {
                return $this->where($field, null, null, 'or');
            }
            if (is_array($field)) {
                return $this->where(function (Builder $query) use ($field): void {
                    $query->where($field);
                }, null, null, 'or');
            }

            return $this->where($field, '=', $operator, 'or');
        }

        return $this->where($field, $operator, $value, 'or');
    }

    /**
     * @param array<mixed> $filter
     */
    public function whereRaw(array $filter, string $boolean = 'and'): static
    {
        $this->clauses[] = [$boolean, $filter];

        return $this;
    }

    /**
     * @param array<mixed> $filter
     */
    public function orWhereRaw(array $filter): static
    {
        return $this->whereRaw($filter, 'or');
    }

    /**
     * @param array<mixed> $values
     */
    public function whereIn(string $field, array $values, string $boolean = 'and', bool $not = false): static
    {
        return $this->whereRaw([$field => [$not ? '$nin' : '$in' => $this->qualifyValues($field, $values)]], $boolean);
    }

    /**
     * @param array<mixed> $values
     */
    public function whereNotIn(string $field, array $values, string $boolean = 'and'): static
    {
        return $this->whereIn($field, $values, $boolean, true);
    }

    /**
     * @param array<mixed> $values
     */
    public function orWhereIn(string $field, array $values): static
    {
        return $this->whereIn($field, $values, 'or');
    }

    /**
     * @param array<mixed> $values
     */
    public function whereBetween(string $field, array $values, string $boolean = 'and', bool $not = false): static
    {
        $condition = [$field => $not ? ['$not' => ['$gte' => $values[0], '$lte' => $values[1]]] : ['$gte' => $values[0], '$lte' => $values[1]]];

        return $this->whereRaw($condition, $boolean);
    }

    /**
     * @param array<mixed> $values
     */
    public function whereNotBetween(string $field, array $values, string $boolean = 'and'): static
    {
        return $this->whereBetween($field, $values, $boolean, true);
    }

    public function whereNull(string $field, string $boolean = 'and'): static
    {
        return $this->whereRaw([$field => null], $boolean);
    }

    public function whereNotNull(string $field, string $boolean = 'and'): static
    {
        return $this->whereRaw([$field => ['$ne' => null]], $boolean);
    }

    public function whereExists(string $field, bool $exists = true, string $boolean = 'and'): static
    {
        return $this->whereRaw([$field => ['$exists' => $exists]], $boolean);
    }

    public function whereType(string $field, int|string $type, string $boolean = 'and'): static
    {
        return $this->whereRaw([$field => ['$type' => $type]], $boolean);
    }

    public function whereSize(string $field, int $size, string $boolean = 'and'): static
    {
        return $this->whereRaw([$field => ['$size' => $size]], $boolean);
    }

    /**
     * @param array<mixed> $filter
     */
    public function whereElemMatch(string $field, array|Closure $filter, string $boolean = 'and'): static
    {
        if ($filter instanceof Closure) {
            $nested = new self($this->model, $this->manager);
            $filter($nested);
            $filter = $nested->compileFilter(false);
        }

        return $this->whereRaw([$field => ['$elemMatch' => $filter]], $boolean);
    }

    public function whereRegex(string $field, string $pattern, string $flags = '', string $boolean = 'and'): static
    {
        return $this->whereRaw([$field => new Regex($pattern, $flags)], $boolean);
    }

    /**
     * @param array<mixed> $options
     */
    public function whereText(string $search, array $options = []): static
    {
        return $this->whereRaw(['$text' => array_merge(['$search' => $search], $options)]);
    }

    /**
     * @param array<mixed> $geometry
     */
    public function whereGeoWithin(string $field, array $geometry): static
    {
        return $this->whereRaw([$field => ['$geoWithin' => ['$geometry' => $geometry]]]);
    }

    /**
     * @param array<mixed> $geometry
     */
    public function whereGeoIntersects(string $field, array $geometry): static
    {
        return $this->whereRaw([$field => ['$geoIntersects' => ['$geometry' => $geometry]]]);
    }

    /**
     * @param array<mixed> $geometry
     */
    public function whereNear(string $field, array $geometry, ?float $maxDistance = null, ?float $minDistance = null): static
    {
        $near = ['$geometry' => $geometry];
        if ($maxDistance !== null) {
            $near['$maxDistance'] = $maxDistance;
        }
        if ($minDistance !== null) {
            $near['$minDistance'] = $minDistance;
        }

        return $this->whereRaw([$field => ['$near' => $near]]);
    }

    public function whereKey(mixed $id): static
    {
        return is_array($id) ? $this->whereIn($this->model->getKeyName(), $id) : $this->where($this->model->getKeyName(), $id);
    }

    public function whereKeyNot(mixed $id): static
    {
        return is_array($id) ? $this->whereNotIn($this->model->getKeyName(), $id) : $this->where($this->model->getKeyName(), '!=', $id);
    }

    /** @param iterable<mixed>|Model $models */
    public function except(iterable|Model $models): static
    {
        if ($models instanceof Model) {
            return $this->whereKeyNot($models->getRawKey());
        }

        $ids = [];
        foreach ($models as $model) {
            $ids[] = $model instanceof Model ? $model->getRawKey() : $model;
        }

        return $this->whereKeyNot($ids);
    }

    public function whereHas(string $relation, ?Closure $callback = null): static
    {
        if (! method_exists($this->model, $relation)) {
            throw new InvalidArgumentException(sprintf('Relationship [%s] is not defined on [%s].', $relation, $this->model::class));
        }
        $instance = $this->model->{$relation}();
        if (! method_exists($instance, 'getExistenceParentKeys')) {
            throw new LogicException(sprintf('Relationship [%s] does not support existence queries.', $relation));
        }
        [$field, $keys] = $instance->getExistenceParentKeys($callback);

        return $this->whereIn($field, $keys);
    }

    public function orWhereHas(string $relation, ?Closure $callback = null): static
    {
        $nested = clone $this;
        $nested->clauses = [];
        $nested->whereHas($relation, $callback);

        return $this->whereRaw($nested->compileFilter(false), 'or');
    }

    public function doesntHave(string $relation, ?Closure $callback = null): static
    {
        $instance = $this->model->{$relation}();
        [$field, $keys] = $instance->getExistenceParentKeys($callback);

        return $this->whereNotIn($field, $keys);
    }

    /**
     * @param array<mixed> $fields
     */
    public function select(array|string ...$fields): static
    {
        $fields = count($fields) === 1 && is_array($fields[0]) ? $fields[0] : $fields;
        $this->options['projection'] = array_fill_keys($fields, 1);

        return $this;
    }

    public function orderBy(string $field, int|string $direction = 'asc'): static
    {
        $this->options['sort'][$field] = in_array($direction, ['desc', -1], true) ? -1 : 1;

        return $this;
    }

    public function orderByDesc(string $field): static
    {
        return $this->orderBy($field, 'desc');
    }

    public function latest(?string $field = null): static
    {
        return $this->orderByDesc($field ?: Model::CREATED_AT);
    }

    public function oldest(?string $field = null): static
    {
        return $this->orderBy($field ?: Model::CREATED_AT);
    }

    public function skip(int $value): static
    {
        $this->options['skip'] = max(0, $value);

        return $this;
    }

    public function offset(int $value): static
    {
        return $this->skip($value);
    }

    public function limit(int $value): static
    {
        $this->options['limit'] = max(0, $value);

        return $this;
    }

    public function take(int $value): static
    {
        return $this->limit($value);
    }

    /**
     * @param array<mixed> $hint
     */
    public function hint(array|string $hint): static
    {
        $this->options['hint'] = $hint;

        return $this;
    }

    public function maxTime(int $milliseconds): static
    {
        $this->options['maxTimeMS'] = $milliseconds;

        return $this;
    }

    /**
     * @param array<mixed> $relations
     */
    public function with(array|string $relations): static
    {
        $relations = is_array($relations) ? $relations : func_get_args();

        foreach ($relations as $key => $value) {
            is_int($key) ? $this->eagerLoads[$value] = null : $this->eagerLoads[$key] = $value;
        }

        return $this;
    }

    /**
     * @param array<mixed> $relations
     */
    public function without(array|string $relations): static
    {
        foreach ((array)$relations as $relation) {
            unset($this->eagerLoads[$relation]);
        }

        return $this;
    }

    /**
     * @param array<mixed> $casts
     */
    public function withCasts(array $casts): static
    {
        $this->model->mergeCasts($casts);

        return $this;
    }

    /**
     * @param array<mixed> $relations
     */
    public function withCount(array|string $relations): static
    {
        foreach ((array)$relations as $key => $value) {
            [$relation, $constraint] = is_int($key) ? [$value, null] : [$key, $value];
            [$relation, $alias] = $this->parseRelationAlias((string)$relation, (string)$relation . '_count');
            $this->relationAggregates[] = [$relation, '*', 'count', $alias, $constraint];
        }

        return $this;
    }

    /**
     * @param array<mixed> $relations
     */
    public function withExists(array|string $relations): static
    {
        foreach ((array)$relations as $key => $value) {
            [$relation, $constraint] = is_int($key) ? [$value, null] : [$key, $value];
            [$relation, $alias] = $this->parseRelationAlias((string)$relation, (string)$relation . '_exists');
            $this->relationAggregates[] = [$relation, '*', 'exists', $alias, $constraint];
        }

        return $this;
    }

    public function withMin(string $relation, string $field): static
    {
        return $this->withAggregate($relation, $field, 'min');
    }

    public function withMax(string $relation, string $field): static
    {
        return $this->withAggregate($relation, $field, 'max');
    }

    public function withSum(string $relation, string $field): static
    {
        return $this->withAggregate($relation, $field, 'sum');
    }

    public function withAvg(string $relation, string $field): static
    {
        return $this->withAggregate($relation, $field, 'avg');
    }

    public function withAggregate(string $relation, string $field, string $function, ?string $alias = null): static
    {
        $this->relationAggregates[] = [$relation, $field, $function, $alias ?: $relation . '_' . $function . '_' . str_replace('.', '_', $field), null];

        return $this;
    }

    public function has(string $relation, ?Closure $callback = null): static
    {
        return $this->whereHas($relation, $callback);
    }

    public function withGlobalScope(string $identifier, callable|Scope $scope): static
    {
        $this->scopes[$identifier] = $scope;

        return $this;
    }

    public function withoutGlobalScope(string $identifier): static
    {
        $this->removedScopes[$identifier] = true;

        return $this;
    }

    public function withoutGlobalScopes(): static
    {
        foreach (array_keys($this->scopes) as $scope) {
            $this->removedScopes[$scope] = true;
        }

        return $this;
    }

    public function withTrashed(): static
    {
        return $this->withoutGlobalScope('softDeletes');
    }

    public function onlyTrashed(): static
    {
        return $this->withoutGlobalScope('softDeletes')->whereNotNull('deleted_at');
    }

    public function withoutTrashed(): static
    {
        return $this->withoutGlobalScope('softDeletes')->whereNull('deleted_at');
    }

    public function allowEmptyFilter(bool $allow = true): static
    {
        $this->allowEmptyFilter = $allow;

        return $this;
    }

    /**
     * @param array<mixed> $columns
     */
    public function get(array $columns = ['*']): Collection
    {
        $query = clone $this;
        if ($columns !== ['*']) {
            $query->select($columns);
        }
        $documents = $query->collection()->find($query->compileFilter(), $query->options);
        $models = array_map(fn ($document) => $this->model->newFromBuilder((array)$document), (array)$documents);
        $models = $this->eagerLoadRelations($models);

        return new Collection($models);
    }

    /**
     * @param array<mixed> $columns
     */
    public function first(array $columns = ['*']): ?Model
    {
        $query = clone $this;
        if ($columns !== ['*']) {
            $query->select($columns);
        }
        $document = $query->collection()->findOne($query->compileFilter(), $query->options);

        if ($document === null || $document === []) {
            return null;
        }
        $models = $this->eagerLoadRelations([$this->model->newFromBuilder((array)$document)]);

        return $models[0];
    }

    /**
     * @param array<mixed> $columns
     */
    public function firstOrFail(array $columns = ['*']): Model
    {
        return $this->first($columns) ?? throw new ModelNotFoundException($this->model::class);
    }

    /**
     * @param array<mixed> $columns
     */
    public function firstOr(array|Closure $columns = ['*'], ?Closure $callback = null): mixed
    {
        if ($columns instanceof Closure) {
            $callback = $columns;
            $columns = ['*'];
        }

        return $this->first($columns) ?? $callback?->__invoke();
    }

    /**
     * @param array<mixed> $columns
     */
    public function sole(array|string $columns = ['*']): Model
    {
        $columns = is_string($columns) ? [$columns] : $columns;
        $models = (clone $this)->limit(2)->get($columns);
        if ($models->count() !== 1) {
            throw new LogicException(sprintf('Expected exactly one [%s] model; found %d.', $this->model::class, $models->count()));
        }

        return $models->first();
    }

    /**
     * @param array<mixed> $columns
     */
    public function find(mixed $id, array $columns = ['*']): ?Model
    {
        return (clone $this)->whereKey($id)->first($columns);
    }

    /**
     * @param array<mixed> $columns
     */
    public function findOrFail(mixed $id, array $columns = ['*']): Model
    {
        return $this->find($id, $columns) ?? throw new ModelNotFoundException($this->model::class, $id);
    }

    /**
     * @param array<mixed> $columns
     */
    public function findOr(mixed $id, array|Closure $columns = ['*'], ?Closure $callback = null): mixed
    {
        if ($columns instanceof Closure) {
            $callback = $columns;
            $columns = ['*'];
        }

        return $this->find($id, $columns) ?? $callback?->__invoke();
    }

    /**
     * @param array<mixed> $columns
     */
    public function findOrNew(mixed $id, array $columns = ['*']): Model
    {
        return $this->find($id, $columns) ?? $this->model->newInstance();
    }

    /**
     * @param array<mixed> $ids
     * @param array<mixed> $columns
     */
    public function findMany(array $ids, array $columns = ['*']): Collection
    {
        return (clone $this)->whereKey($ids)->get($columns);
    }

    public function count(): int
    {
        return $this->collection()->countDocuments($this->compileFilter());
    }

    public function doesntExist(): bool
    {
        return ! $this->exists();
    }

    public function min(string $field): mixed
    {
        return $this->scalarAggregate($field, '$min');
    }

    public function max(string $field): mixed
    {
        return $this->scalarAggregate($field, '$max');
    }

    public function sum(string $field): float|int
    {
        return $this->scalarAggregate($field, '$sum') ?? 0;
    }

    public function avg(string $field): float|int|null
    {
        return $this->scalarAggregate($field, '$avg');
    }

    public function average(string $field): float|int|null
    {
        return $this->avg($field);
    }

    public function exists(): bool
    {
        $query = clone $this;
        $query->eagerLoads = [];

        return $query->limit(1)->first([$this->model->getKeyName()]) !== null;
    }

    public function value(string $field): mixed
    {
        return $this->first([$field])?->getAttribute($field);
    }

    public function valueOrFail(string $field): mixed
    {
        return $this->firstOrFail([$field])->getAttribute($field);
    }

    public function pluck(string $field, ?string $key = null): Collection
    {
        return $this->get(array_values(array_filter([$field, $key])))->mapWithKeys(function (Model $model, int $index) use ($field, $key) {
            return [$key ? $model->getAttribute($key) : $index => $model->getAttribute($field)];
        });
    }

    /**
     * @param array<mixed> $columns
     */
    public function paginate(?int $perPage = null, array $columns = ['*'], string $pageName = 'page', ?int $page = null): LengthAwarePaginator
    {
        $perPage ??= $this->model->getPerPage();
        $page ??= LengthAwarePaginator::resolveCurrentPage($pageName);
        $total = (clone $this)->count();
        $items = (clone $this)->skip(($page - 1) * $perPage)->limit($perPage)->get($columns);

        return new LengthAwarePaginator($items, $total, $perPage, $page, ['pageName' => $pageName]);
    }

    /**
     * @param array<mixed> $columns
     */
    public function simplePaginate(?int $perPage = null, array $columns = ['*'], string $pageName = 'page', ?int $page = null): Paginator
    {
        $perPage ??= $this->model->getPerPage();
        $page ??= Paginator::resolveCurrentPage($pageName);
        $items = (clone $this)->skip(($page - 1) * $perPage)->limit($perPage + 1)->get($columns);

        return new Paginator($items, $perPage, $page, ['pageName' => $pageName]);
    }

    /**
     * @param array<mixed> $columns
     * @return CursorPaginator<int, Model>
     */
    public function cursorPaginate(?int $perPage = null, array $columns = ['*'], string $cursorName = 'cursor', PageCursor|string|null $cursor = null): CursorPaginator
    {
        $perPage ??= $this->model->getPerPage();
        $cursor = is_string($cursor) ? PageCursor::fromEncoded($cursor) : ($cursor ?? CursorPaginator::resolveCurrentCursor($cursorName));
        $field = $this->model->getKeyName();
        $query = clone $this;
        $forward = $cursor?->pointsToPreviousItems() !== true;
        if ($cursor !== null) {
            $query->where($field, $forward ? '>' : '<', $cursor->parameter($field));
        }
        $items = $query->orderBy($field, $forward ? 'asc' : 'desc')->limit($perPage + 1)->get($columns);
        if (! $forward) {
            $items = new Collection($items->reverse()->values());
        }

        return new CursorPaginator($items, $perPage, $cursor, ['cursorName' => $cursorName, 'parameters' => [$field]]);
    }

    public function chunk(int $count, callable $callback): bool
    {
        $page = 0;
        do {
            $results = (clone $this)->skip($page * $count)->limit($count)->get();
            if ($results->isEmpty()) {
                break;
            }
            if ($callback($results, $page + 1) === false) {
                return false;
            }
            ++$page;
        } while ($results->count() === $count);

        return true;
    }

    public function cursor(int $batchSize = 0): Cursor
    {
        $batchSize = $batchSize ?: (int)config('mongodb.cursor_batch_size', 1000);
        $command = array_filter([
            'find' => $this->model->getTable(),
            'filter' => $this->compileFilter(),
            'projection' => $this->options['projection'] ?? null,
            'sort' => $this->options['sort'] ?? null,
            'skip' => $this->options['skip'] ?? null,
            'limit' => $this->options['limit'] ?? null,
            'hint' => $this->options['hint'] ?? null,
            'maxTimeMS' => $this->options['maxTimeMS'] ?? null,
            'batchSize' => $batchSize,
        ], fn ($value) => $value !== null);

        return new Cursor($this->manager, $this->database(), $this->model->getTable(), $command, [], fn (array $document) => $this->model->newFromBuilder($document));
    }

    public function rawCursor(int $batchSize = 0): Cursor
    {
        $batchSize = $batchSize ?: (int)config('mongodb.cursor_batch_size', 1000);
        $command = array_filter([
            'find' => $this->model->getTable(),
            'filter' => $this->compileFilter(),
            'projection' => $this->options['projection'] ?? null,
            'sort' => $this->options['sort'] ?? null,
            'skip' => $this->options['skip'] ?? null,
            'limit' => $this->options['limit'] ?? null,
            'batchSize' => $batchSize,
        ], fn ($value) => $value !== null);

        return new Cursor($this->manager, $this->database(), $this->model->getTable(), $command);
    }

    /** @return LazyCollection<int, Model> */
    public function lazy(int $batchSize = 0): LazyCollection
    {
        return $this->cursor($batchSize)->lazy();
    }

    public function chunkById(int $count, callable $callback, ?string $field = null): bool
    {
        $field ??= $this->model->getKeyName();
        $lastId = null;
        do {
            $query = (clone $this)->orderBy($field)->limit($count);
            if ($lastId !== null) {
                $query->where($field, '>', $lastId);
            }
            $results = $query->get();
            if ($results->isEmpty()) {
                break;
            }
            if ($callback($results) === false) {
                return false;
            }
            $lastId = $results->last()->getAttribute($field);
        } while ($results->count() === $count);

        return true;
    }

    /** @return LazyCollection<int, Model> */
    public function lazyById(int $chunkSize = 1000, ?string $field = null): LazyCollection
    {
        return new LazyCollection(function () use ($chunkSize, $field) {
            $field ??= $this->model->getKeyName();
            $lastId = null;
            do {
                $query = (clone $this)->orderBy($field)->limit($chunkSize);
                if ($lastId !== null) {
                    $query->where($field, '>', $lastId);
                }
                $models = $query->get();

                foreach ($models as $model) {
                    $lastId = $model->getAttribute($field);
                    yield $model;
                }
            } while ($models->count() === $chunkSize);
        });
    }

    /**
     * @param array<mixed> $attributes
     */
    public function create(array $attributes): Model
    {
        $model = $this->model->newInstance();
        $model->fill($attributes)->save();

        return $model;
    }

    /**
     * @param array<mixed> $attributes
     * @param array<mixed> $values
     */
    public function firstOrCreate(array $attributes, array $values = []): Model
    {
        $query = (clone $this)->where($attributes);
        if (($model = $query->first()) !== null) {
            return $model;
        }

        try {
            return $this->create(array_merge($attributes, $values));
        } catch (Throwable $throwable) {
            return (clone $this)->where($attributes)->first() ?? throw $throwable;
        }
    }

    /**
     * @param array<mixed> $attributes
     * @param array<mixed> $values
     */
    public function firstOrNew(array $attributes, array $values = []): Model
    {
        return (clone $this)->where($attributes)->first() ?? $this->model->newInstance(array_merge($attributes, $values));
    }

    /**
     * @param array<mixed> $attributes
     * @param array<mixed> $values
     */
    public function updateOrCreate(array $attributes, array $values = []): Model
    {
        $model = (clone $this)->where($attributes)->first();
        if ($model === null) {
            return $this->create(array_merge($attributes, $values));
        }
        $model->fill($values)->save();

        return $model;
    }

    /**
     * @param array<mixed> $attributes
     * @param array<mixed> $values
     */
    public function updateOrInsert(array $attributes, array $values = []): bool
    {
        $filter = (clone $this)->where($attributes)->compileFilter();
        $result = $this->collection()->updateOne($filter, [
            '$set' => $values,
            '$setOnInsert' => $attributes,
        ], ['upsert' => true]);

        return $result->isAcknowledged();
    }

    public function touch(?string $field = null): int|false
    {
        if (! $this->model->usesTimestamps() && $field === null) {
            return false;
        }

        return $this->updateRaw(['$set' => [$field ?: Model::UPDATED_AT => $this->model->freshTimestamp()]]);
    }

    /**
     * @param array<mixed> $document
     * @param array<mixed> $options
     */
    public function insert(array $document, array $options = []): bool
    {
        $result = $this->collection()->insertOne($document, $options);

        return $result->isAcknowledged();
    }

    /**
     * @param array<mixed> $document
     * @param array<mixed> $options
     */
    public function insertGetId(array $document, array $options = []): mixed
    {
        $result = $this->collection()->insertOne($document, $options);
        $this->ensureAcknowledged($result->isAcknowledged(), 'insert');

        return $result->getInsertedId();
    }

    /**
     * @param array<mixed> $documents
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function insertMany(array $documents, array $options = []): array
    {
        $result = $this->collection()->insertMany($documents, $options);
        $this->ensureAcknowledged($result->isAcknowledged(), 'insertMany');

        return $result->getInsertedIDs();
    }

    /**
     * @param array<mixed> $attributes
     * @param array<mixed> $options
     */
    public function update(array $attributes, array $options = []): int
    {
        if ($this->model->usesTimestamps() && ! array_key_exists(Model::UPDATED_AT, $attributes)) {
            $attributes[Model::UPDATED_AT] = $this->model->freshTimestamp();
        }

        return $this->updateRaw(['$set' => $attributes], $options);
    }

    /**
     * @param array<mixed> $update
     * @param array<mixed> $options
     */
    public function updateRaw(array $update, array $options = []): int
    {
        $filter = $this->guardedWriteFilter();

        $result = $this->collection()->updateMany($filter, $update, $options);
        $this->ensureAcknowledged($result->isAcknowledged(), 'update');

        return $result->getModifiedCount();
    }

    /**
     * @param array<mixed> $attributes
     * @param array<mixed> $options
     */
    public function upsert(array $attributes, array $options = []): int
    {
        return $this->updateRaw(['$set' => $attributes], array_merge($options, ['upsert' => true]));
    }

    /**
     * @param array<mixed> $document
     * @param array<mixed> $options
     */
    public function replace(array $document, array $options = []): int
    {
        $result = $this->collection()->replaceOne($this->guardedWriteFilter(), $document, $options);
        $this->ensureAcknowledged($result->isAcknowledged(), 'replace');

        return $result->getModifiedCount();
    }

    /**
     * @param array<mixed> $operations
     * @param array<mixed> $options
     */
    public function bulkWrite(array $operations, array $options = []): BulkWriteResult
    {
        return $this->collection()->bulkWrite($operations, $options);
    }

    /**
     * @param array<mixed> $options
     */
    public function delete(array $options = []): int
    {
        if ($this->model->usesSoftDeletes()) {
            $attributes = ['deleted_at' => $this->model->freshTimestamp()];
            if ($this->model->usesTimestamps()) {
                $attributes[Model::UPDATED_AT] = $this->model->freshTimestamp();
            }

            return $this->updateRaw(['$set' => $attributes], $options);
        }

        return $this->deleteDocuments($options);
    }

    /**
     * @param array<mixed> $options
     */
    public function forceDelete(array $options = []): int
    {
        return $this->deleteDocuments($options);
    }

    public function restore(): int
    {
        $attributes = ['deleted_at' => null];
        if ($this->model->usesTimestamps()) {
            $attributes[Model::UPDATED_AT] = $this->model->freshTimestamp();
        }

        return $this->withTrashed()->updateRaw(['$set' => $attributes]);
    }

    /**
     * @param array<mixed> $extra
     */
    public function increment(string $field, float|int $amount = 1, array $extra = []): int
    {
        if ($this->model->usesTimestamps() && ! array_key_exists(Model::UPDATED_AT, $extra)) {
            $extra[Model::UPDATED_AT] = $this->model->freshTimestamp();
        }
        $update = ['$inc' => [$field => $amount]];
        if ($extra !== []) {
            $update['$set'] = $extra;
        }

        return $this->updateRaw($update);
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
        return $this->updateRaw(['$push' => [$field => $value]]);
    }

    public function pull(string $field, mixed $value): int
    {
        return $this->updateRaw(['$pull' => [$field => $value]]);
    }

    public function addToSet(string $field, mixed $value): int
    {
        return $this->updateRaw(['$addToSet' => [$field => $value]]);
    }

    /**
     * @param array<mixed> $pipeline
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function aggregate(array $pipeline, array $options = []): array
    {
        $filter = $this->compileFilter();
        if ($filter !== []) {
            array_unshift($pipeline, ['$match' => $filter]);
        }

        return (array)$this->collection()->aggregate($pipeline, $options);
    }

    /**
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function distinct(string $field, array $options = []): array
    {
        return (array)$this->collection()->distinct($field, $this->compileFilter(), $options);
    }

    /**
     * @return array<mixed>
     */
    public function explain(string $verbosity = 'queryPlanner'): array
    {
        $command = ['find' => $this->model->getTable(), 'filter' => $this->compileFilter()];

        return $this->manager->command(['explain' => $command, 'verbosity' => $verbosity], $this->database());
    }

    /**
     * @param array<mixed> $pipeline
     * @param array<mixed> $options
     */
    public function watch(array $pipeline = [], array $options = []): ChangeStream
    {
        return new ChangeStream($this->manager, $this->database(), $this->model->getTable(), $pipeline, $options);
    }

    /**
     * @param array<mixed> $models
     * @return array<mixed>
     */
    public function eagerLoadRelations(array $models): array
    {
        $loads = [];
        foreach ($this->eagerLoads as $name => $constraint) {
            [$relationName, $nested] = array_pad(explode('.', $name, 2), 2, null);
            $loads[$relationName] ??= ['constraint' => null, 'nested' => []];
            if ($nested === null) {
                $loads[$relationName]['constraint'] = $constraint;
            } else {
                $loads[$relationName]['nested'][$nested] = $constraint;
            }
        }

        foreach ($loads as $relationName => $load) {
            if (! method_exists($this->model, $relationName)) {
                continue;
            }
            $relation = $this->model->{$relationName}();
            if ($load['constraint'] instanceof Closure) {
                $load['constraint']($relation->getQuery());
            }
            $relation->eagerLoad($models, $relationName);
            if ($load['nested'] !== []) {
                $related = [];

                foreach ($models as $model) {
                    $value = $model->getRelation($relationName);
                    if ($value instanceof Model) {
                        $related[] = $value;
                    } elseif ($value instanceof Traversable || is_array($value)) {
                        foreach ($value as $item) {
                            if ($item instanceof Model) {
                                $related[] = $item;
                            }
                        }
                    }
                }
                (new Collection($related))->load($load['nested']);
            }
        }

        foreach ($this->relationAggregates as [$relationName, $field, $function, $alias, $constraint]) {
            if (! method_exists($this->model, $relationName)) {
                continue;
            }
            $relation = $this->model->{$relationName}();
            if ($constraint instanceof Closure) {
                $constraint($relation->getQuery());
            }
            $aggregateValues = $relation->eagerAggregate($models, $field, $function);
            if ($aggregateValues !== null) {
                foreach ($models as $model) {
                    $default = match ($function) {
                        'count' => 0,
                        'exists' => false,
                        'sum' => 0,
                        default => null,
                    };
                    $model->setAttribute($alias, $aggregateValues[(string)$model->getRawKey()] ?? $default);
                }
                continue;
            }
            if (! isset($this->eagerLoads[$relationName])) {
                $relation->eagerLoad($models, $relationName);
            }

            foreach ($models as $model) {
                $value = $model->getRelation($relationName);
                $items = $value instanceof Collection ? $value : new Collection(array_filter([$value]));
                $values = $field === '*' ? $items : $items->map(fn (Model $related) => $related->getAttribute($field));
                $aggregate = match ($function) {
                    'count' => $items->count(),
                    'exists' => $items->isNotEmpty(),
                    'min' => $values->min(),
                    'max' => $values->max(),
                    'sum' => $values->sum(),
                    'avg' => $values->avg(),
                    default => throw new InvalidArgumentException(sprintf('Unsupported relation aggregate [%s].', $function)),
                };
                $model->setAttribute($alias, $aggregate);
            }
        }

        return $models;
    }

    /**
     * @return array<mixed>
     */
    public function compileFilter(bool $applyScopes = true): array
    {
        if ($applyScopes) {
            $this->applyScopes();
        }
        if ($this->clauses === []) {
            return [];
        }
        $filter = [];

        foreach ($this->clauses as [$boolean, $condition]) {
            if ($filter === []) {
                $filter = $condition;

                continue;
            }
            $filter = [$boolean === 'or' ? '$or' : '$and' => [$filter, $condition]];
        }

        return $filter;
    }

    private function collection(): MongoCollection
    {
        return $this->manager->collection($this->model->getTable(), $this->model->getConnectionName());
    }

    private function database(): string
    {
        return $this->model->getConnectionName() ?: (string)config('mongodb.default', 'default');
    }

    private function applyScopes(): void
    {
        if ($this->scopesApplied) {
            return;
        }
        $this->scopesApplied = true;

        foreach ($this->scopes as $identifier => $scope) {
            if (isset($this->removedScopes[$identifier])) {
                continue;
            }
            $scope instanceof Scope ? $scope->apply($this, $this->model) : $scope($this, $this->model);
        }
    }

    /**
     * @return array<mixed>
     */
    private function operatorCondition(string $field, string $operator, mixed $value): array
    {
        $mongoOperator = match ($operator) {
            '=', '==', 'eq' => null,
            '!=', '<>', 'ne' => '$ne',
            '>', 'gt' => '$gt',
            '>=', 'gte' => '$gte',
            '<', 'lt' => '$lt',
            '<=', 'lte' => '$lte',
            'in' => '$in',
            'not in', 'nin' => '$nin',
            default => throw new InvalidArgumentException(sprintf('Unsupported MongoDB operator [%s].', $operator)),
        };

        return [$field => $mongoOperator === null ? $value : [$mongoOperator => $value]];
    }

    /**
     * @param array<mixed> $values
     * @return array<mixed>
     */
    private function qualifyValues(string $field, array $values): array
    {
        return $field === $this->model->getKeyName() ? array_map($this->model->qualifyKey(...), $values) : $values;
    }

    private function scalarAggregate(string $field, string $operator): mixed
    {
        $result = $this->aggregate([['$group' => ['_id' => null, 'value' => [$operator => '$' . $field]]]]);

        return $result[0]['value'] ?? null;
    }

    /**
     * @return array<mixed>
     */
    private function parseRelationAlias(string $relation, string $default): array
    {
        $parts = preg_split('/\s+as\s+/i', $relation, 2);

        return count($parts) === 2 ? [$parts[0], $parts[1]] : [$relation, $default];
    }

    /**
     * @return array<mixed>
     */
    private function guardedWriteFilter(): array
    {
        $hasExplicitFilter = $this->clauses !== [];
        $filter = $this->compileFilter();
        if (! $hasExplicitFilter && ! $this->allowEmptyFilter) {
            throw new UnsafeWriteException('Refusing to update or delete without a filter. Call allowEmptyFilter() explicitly.');
        }

        return $filter;
    }

    /**
     * @param array<mixed> $options
     */
    private function deleteDocuments(array $options): int
    {
        $result = $this->collection()->deleteMany($this->guardedWriteFilter(), $options);
        $this->ensureAcknowledged($result->isAcknowledged(), 'delete');

        return $result->getDeletedCount();
    }

    private function ensureAcknowledged(bool $acknowledged, string $operation): void
    {
        if (! $acknowledged) {
            throw new MongoException(sprintf('MongoDB %s on model [%s] was not acknowledged.', $operation, $this->model::class));
        }
    }
}
