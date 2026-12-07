<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Pharaonic\Laravel\Categories\Exceptions\RetryableWriteException;
use Stringable;
use Throwable;

/**
 * The categorizables rows of categorized models: how a model is stored there,
 * the row lock that serializes the writes of one model, and reading its links.
 *
 * @internal
 */
final class CategorizableLinks
{
    public const TYPE_LENGTH = 191;

    public const KEY_LENGTH = 64;

    /**
     * The morph type and key the categorizables table stores for a saved model.
     *
     * @return array{0: string, 1: int|string}
     *
     * @throws InvalidArgumentException for an unsaved model, or a type or key that does not fit
     */
    public static function morph(Model $model): array
    {
        $key = $model->getKey();

        if (! $model->exists || ! (is_int($key) || is_string($key) || $key instanceof Stringable) || (string) $key === '') {
            throw new InvalidArgumentException(MessageFormatter::format('unsaved_model', ['model' => get_class($model)]));
        }

        $type = $model->getMorphClass();

        if (mb_strlen($type) > self::TYPE_LENGTH) {
            throw new InvalidArgumentException(MessageFormatter::format('type_too_long', [
                'model' => get_class($model),
                'max' => self::TYPE_LENGTH,
            ]));
        }

        $keyType = ModelResolver::keyType();
        $string = (string) $key;

        if ($keyType === 'integer') {
            if (! is_int($key) && preg_match('/^[0-9]+$/', $string) !== 1) {
                throw new InvalidArgumentException(MessageFormatter::format('key_mismatch', [
                    'model' => get_class($model),
                    'type' => $keyType,
                ]));
            }

            return [$type, (int) $string];
        }

        $patterns = [
            'uuid' => '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            'ulid' => '/^[0-9A-HJKMNP-TV-Z]{26}$/i',
        ];

        if (isset($patterns[$keyType]) && preg_match($patterns[$keyType], $string) !== 1) {
            throw new InvalidArgumentException(MessageFormatter::format('key_mismatch', [
                'model' => get_class($model),
                'type' => $keyType,
            ]));
        }

        if (mb_strlen($string) > self::KEY_LENGTH) {
            throw new InvalidArgumentException(MessageFormatter::format('key_too_long', [
                'model' => get_class($model),
                'max' => self::KEY_LENGTH,
            ]));
        }

        return [$type, $string];
    }

    /**
     * Serialize the category writes of this model for the rest of the
     * transaction.
     *
     * On MySQL, MariaDB and PostgreSQL the model's own row is locked for
     * update when it lives on the categories connection. On SQLite, whose
     * writes are serialized by the database file, the transaction takes the
     * write lock at once: a SQLite transaction that reads before it writes
     * fails ("database is locked") instead of waiting for another writer.
     */
    public static function lock(ConnectionInterface $connection, Model $model): void
    {
        if (ConnectionInspector::driver($connection) === 'sqlite') {
            RowLocker::serialize($connection);

            return;
        }

        if (ConnectionInspector::name($model->getConnection()) !== ConnectionInspector::name($connection)) {
            return;
        }

        $connection->table($model->getTable())
            ->where($model->getKeyName(), $model->getKey())
            ->lockForUpdate()
            ->pluck($model->getKeyName());
    }

    /**
     * The links of the model, with the type of each category: [category key => link].
     * With a type column value, only links to categories of that type.
     *
     * @return array<string, array{id: int, category_id: int|string, type: string, position: int, primary: bool}>
     */
    public static function current(Model $model, ?string $typeColumn = null): array
    {
        [$morphType, $morphKey] = self::morph($model);

        $categorizable = ModelResolver::categorizable();
        $category = ModelResolver::category();
        $links = $categorizable->getTable();
        $categories = $category->getTable();

        $query = $categorizable->newQuery()->toBase()
            ->join($categories, $categories.'.'.$category->getKeyName(), '=', $links.'.category_id')
            ->where($links.'.categorizable_type', $morphType)
            ->where($links.'.categorizable_id', $morphKey)
            ->select([
                $links.'.id', $links.'.category_id', $links.'.position', $links.'.is_primary', $categories.'.type',
            ])
            ->orderBy($links.'.position')
            ->orderBy($links.'.id');

        if ($typeColumn !== null) {
            $query->where($categories.'.type', $typeColumn);
        }

        $current = [];

        foreach ($query->get() as $row) {
            $row = (array) $row;
            $categoryKey = $row['category_id'];

            $current[CategoryResolver::keyString($categoryKey)] = [
                'id' => (int) self::string($row['id']),
                'category_id' => is_int($categoryKey) ? $categoryKey : self::string($categoryKey),
                'type' => self::string($row['type']),
                'position' => (int) self::string($row['position']),
                'primary' => $row['is_primary'] !== null && (bool) $row['is_primary'],
            ];
        }

        return $current;
    }

    /**
     * Insert links in one statement. A category deleted since it was read (a
     * foreign key refuses the row), or a link another connection added
     * meanwhile (the unique index refuses it), makes the write run again.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function insert(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $categorizable = ModelResolver::categorizable();

        try {
            TransactionRunner::savepoint($categorizable->getConnection(), static function () use ($categorizable, $rows): void {
                $categorizable->newQuery()->toBase()->insert($rows);
            });
        } catch (Throwable $exception) {
            if (QueryErrorDetector::isForeignKeyViolation($exception) || QueryErrorDetector::isUniqueViolation($exception)) {
                throw new RetryableWriteException(MessageFormatter::format('concurrent_change'), 0, $exception);
            }

            throw $exception;
        }
    }

    /**
     * Delete links by their ids.
     *
     * @param  list<int>  $ids
     */
    public static function delete(array $ids): void
    {
        if ($ids !== []) {
            ModelResolver::categorizable()->newQuery()->toBase()->whereIn('id', $ids)->delete();
        }
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
