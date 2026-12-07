<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Pharaonic\Laravel\Categories\Support\CategoryResolver;
use Pharaonic\Laravel\Categories\Support\CategoryTree;
use Pharaonic\Laravel\Categories\Support\ConnectionInspector;
use Pharaonic\Laravel\Categories\Support\MessageFormatter;
use Pharaonic\Laravel\Categories\Support\ModelResolver;
use Pharaonic\Laravel\Categories\Support\TransactionRunner;

/**
 * Bring the closure table back in step with parent_id (after rows were
 * changed outside the package), and delete the links of models that no
 * longer exist (left by mass deletes, which fire no model events). A dry run
 * unless --apply is given. Exits with 1 when a parent chain loops, which only
 * a person can fix.
 *
 * The closure check reads every category and closure row into memory.
 */
final class RepairCategoriesCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'categories:repair
        {--apply : Repair; without it the command only reports}';

    /**
     * @var string
     */
    protected $description = 'Rebuild the category closure table and delete links of missing models';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');

        if (! $apply) {
            $this->line(MessageFormatter::format('command_dry_run'));
        }

        $healthy = $this->repairClosure($apply);
        $this->repairOrphans($apply);

        return $healthy ? 0 : 1;
    }

    private function repairClosure(bool $apply): bool
    {
        $connection = ModelResolver::category()->getConnection();

        /** @var array{0: int, 1: int, 2: list<string>} $result */
        $result = TransactionRunner::run($connection, function () use ($apply): array {
            $category = ModelResolver::category();
            $keyName = $category->getKeyName();
            $query = $category->newQuery()->toBase();

            if ($apply) {
                CategoryTree::lockChains($category->getConnection(), []);
                $query->lockForUpdate();
            }

            $parents = [];
            $keys = [];

            foreach ($query->get([$keyName, 'parent_id']) as $row) {
                $row = (array) $row;
                $key = CategoryResolver::keyString($row[$keyName]);
                $keys[$key] = CategoryTree::key($row[$keyName]);
                $parents[$key] = $row['parent_id'] === null ? null : CategoryResolver::keyString($row['parent_id']);
            }

            [$expected, $looping] = $this->expected($parents, $keys);

            $actual = [];

            foreach (CategoryTree::closure()->get(['ancestor_id', 'descendant_id', 'depth']) as $row) {
                $row = (array) $row;
                $descendant = CategoryResolver::keyString($row['descendant_id']);

                // The rows of looping categories stay as they are.
                if (isset($looping[$descendant])) {
                    continue;
                }

                $actual[CategoryResolver::keyString($row['ancestor_id']).'|'.$descendant] = [
                    CategoryTree::key($row['ancestor_id']),
                    CategoryTree::key($row['descendant_id']),
                    is_numeric($row['depth']) ? (int) $row['depth'] : -1,
                ];
            }

            $missing = [];
            $extra = [];

            foreach ($expected as $pair => $row) {
                if (! isset($actual[$pair]) || $actual[$pair][2] !== $row[2]) {
                    $missing[$pair] = $row;
                }
            }

            foreach ($actual as $pair => $row) {
                if (! isset($expected[$pair]) || $expected[$pair][2] !== $row[2]) {
                    $extra[$pair] = $row;
                }
            }

            if ($apply) {
                foreach ($extra as [$ancestor, $descendant]) {
                    CategoryTree::closure()->where('ancestor_id', $ancestor)->where('descendant_id', $descendant)->delete();
                }

                $rows = [];

                foreach ($missing as [$ancestor, $descendant, $depth]) {
                    $rows[] = ['ancestor_id' => $ancestor, 'descendant_id' => $descendant, 'depth' => $depth];
                }

                foreach (array_chunk($rows, CategoryTree::CHUNK) as $chunk) {
                    CategoryTree::closure()->insert($chunk);
                }
            }

            return [count($missing), count($extra), array_keys($looping)];
        });

        [$missing, $extra, $looping] = $result;

        if ($looping !== []) {
            $this->error(MessageFormatter::format('repair_cycle', ['categories' => implode(', ', $looping)]));
        }

        $this->line(MessageFormatter::format($apply ? 'repair_closure_fixed' : 'repair_closure_found', [
            'missing' => $missing,
            'extra' => $extra,
        ]));

        return $looping === [];
    }

    /**
     * The closure rows parent_id describes, and the categories whose parent
     * chain loops (or reaches a loop), which get none.
     *
     * @param  array<string, string|null>  $parents
     * @param  array<string, int|string>  $keys
     * @return array{0: array<string, array{0: int|string, 1: int|string, 2: int}>, 1: array<string, true>}
     */
    private function expected(array $parents, array $keys): array
    {
        $expected = [];
        $looping = [];

        foreach ($parents as $key => $parent) {
            $chain = [$key => 0];
            $current = $parent;
            $depth = 0;

            while ($current !== null && array_key_exists($current, $parents)) {
                if (isset($chain[$current])) {
                    $looping[$key] = true;

                    continue 2;
                }

                $chain[$current] = ++$depth;
                $current = $parents[$current];
            }

            foreach ($chain as $ancestor => $distance) {
                $expected[$ancestor.'|'.$key] = [$keys[$ancestor], $keys[$key], $distance];
            }
        }

        ksort($looping, SORT_STRING);

        return [$expected, $looping];
    }

    private function repairOrphans(bool $apply): void
    {
        $links = ModelResolver::categorizable();
        $table = $links->getTable();
        $types = $links->newQuery()->toBase()->distinct()->orderBy('categorizable_type')->pluck('categorizable_type');

        foreach ($types as $type) {
            $type = is_scalar($type) ? (string) $type : '';
            $class = Relation::getMorphedModel($type) ?? $type;

            if (! class_exists($class) || ! is_a($class, Model::class, true)) {
                $this->warn(MessageFormatter::format('repair_unknown_type', ['type' => $type]));

                continue;
            }

            $model = new $class;

            if (ConnectionInspector::name($model->getConnection()) !== ConnectionInspector::name($links->getConnection())) {
                $this->warn(MessageFormatter::format('repair_other_connection', ['type' => $type]));

                continue;
            }

            $query = $links->newQuery()->toBase()
                ->where($table.'.categorizable_type', $type)
                ->whereNotExists(function (QueryBuilder $exists) use ($model, $table): void {
                    $exists->from($model->getTable());

                    if (ConnectionInspector::castsKeys($exists->getConnection())) {
                        $grammar = $exists->getGrammar();
                        // Identifiers wrapped by the grammar; the key is compared as the stored string.
                        /** @var literal-string&non-falsy-string $sql */
                        $sql = ConnectionInspector::keyAsString($exists->getConnection(), $grammar->wrap($model->getQualifiedKeyName())).' = '.$grammar->wrap($table.'.categorizable_id');
                        $exists->whereRaw($sql);
                    } else {
                        $exists->whereColumn($model->getQualifiedKeyName(), '=', $table.'.categorizable_id');
                    }
                });

            $count = $apply ? (clone $query)->delete() : $query->count();

            $this->line(MessageFormatter::format($apply ? 'repair_orphans_deleted' : 'repair_orphans_found', [
                'count' => $count,
                'type' => $type,
            ]));
        }
    }
}
