<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Categories\Models\Categorizable;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Symfony\Component\Process\Process;

/*
 * Separate PHP processes, each with its own connection, act at the same
 * moment. On SQLite the database file serializes the writes; on MySQL,
 * MariaDB and PostgreSQL (CATEGORIES_DB) they run in parallel.
 */

const CONCURRENCY_WORKERS = 8;

// More writers than TransactionRunner::ATTEMPTS: each round of a slug race
// lets only one of them through.
const CONCURRENCY_SLUG_WORKERS = 12;

/**
 * The closure table holds exactly the ancestors parent_id describes.
 */
function concurrencyAssertClosureMatchesParents(): void
{
    $parents = Category::query()->pluck('parent_id', 'id')->all();
    $expected = [];

    foreach ($parents as $id => $parent) {
        $depth = 0;
        $expected[] = $id.'>'.$id.'@0';

        for ($current = $parent; $current !== null; $current = $parents[$current]) {
            $expected[] = $current.'>'.$id.'@'.++$depth;
            test()->assertLessThan(100, $depth, 'The parent chain loops.');
        }
    }

    $actual = DB::table('category_closure')->get()->map(static function ($row): string {
        return $row->ancestor_id.'>'.$row->descendant_id.'@'.$row->depth;
    })->all();

    sort($expected);
    sort($actual);

    test()->assertSame($expected, $actual);
}

/**
 * Run $workers processes together; each gets its arguments from $arguments.
 *
 * @param  array<string, string>  $env
 * @param  callable(int): list<string>  $arguments
 * @return list<string>
 */
function concurrencyRace(array $env, callable $arguments, int $workers = CONCURRENCY_WORKERS): array
{
    $start = (string) (microtime(true) + 3);
    $processes = [];

    for ($i = 0; $i < $workers; $i++) {
        $args = $arguments($i);
        $action = array_shift($args);
        $process = new Process(
            array_merge([PHP_BINARY, '-d', 'display_errors=stderr', __DIR__.'/../Concurrency/worker.php', $action, $start], $args),
            null,
            $env,
            null,
            60
        );
        $process->start();
        $processes[] = $process;
    }

    $results = [];

    foreach ($processes as $process) {
        $process->wait();
        test()->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
        $results[] = trim($process->getOutput());
    }

    return $results;
}

beforeEach(function () {
    // Every row the test makes goes to a database the workers can open.
    $this->env = $this->useSharedDatabase();
});

test('opposite moves never make a cycle', function () {
    $a = Category::create(['name' => 'A']);
    $b = Category::create(['name' => 'B']);
    Category::create(['name' => 'A1', 'parent_id' => $a->getKey()]);
    Category::create(['name' => 'B1', 'parent_id' => $b->getKey()]);

    $results = concurrencyRace($this->env, function (int $i) use ($a, $b): array {
        return $i % 2 === 0
            ? ['move', (string) $a->getKey(), (string) $b->getKey()]
            : ['move', (string) $b->getKey(), (string) $a->getKey()];
    });

    $this->assertContains('moved', $results);
    $this->assertSame([], array_diff($results, ['moved', 'refused']));

    $parents = [$a->fresh()->parent_id, $b->fresh()->parent_id];
    $this->assertContains(null, $parents, 'One of them must stay a root.');
    concurrencyAssertClosureMatchesParents();
});

test('children created while their parent moves get the new ancestors', function () {
    $x = Category::create(['name' => 'X']);
    $c = Category::create(['name' => 'C', 'parent_id' => $x->getKey()]);
    $y = Category::create(['name' => 'Y']);

    $results = concurrencyRace($this->env, function (int $i) use ($x, $y, $c): array {
        return $i === 0
            ? ['move', (string) $x->getKey(), (string) $y->getKey()]
            : ['create', (string) $c->getKey()];
    });

    $this->assertSame('moved', $results[0]);
    $this->assertSame(CONCURRENCY_WORKERS - 1, Category::query()->where('parent_id', $c->getKey())->count());
    $this->assertSame(CONCURRENCY_WORKERS - 1, $y->fresh()->descendants()->where('name', 'Child')->count());
    concurrencyAssertClosureMatchesParents();
});

test('children created while their tree is deleted are never orphaned', function () {
    $root = Category::create(['name' => 'Root']);
    $branch = Category::create(['name' => 'Branch', 'parent_id' => $root->getKey()]);

    $results = concurrencyRace($this->env, function (int $i) use ($root, $branch): array {
        return $i === 0 ? ['delete', (string) $root->getKey()] : ['create', (string) $branch->getKey()];
    });

    $this->assertSame('deleted', $results[0]);
    $this->assertSame(0, Category::query()->count());
    $this->assertSame(0, DB::table('category_closure')->count());
});

test('the same name created in separate trees gets separate slugs', function () {
    // The writers share no locked row; only the unique slug index stops
    // two of them from taking the same slug, and the loser runs again.
    $roots = [];

    for ($i = 0; $i < CONCURRENCY_SLUG_WORKERS; $i++) {
        $roots[] = Category::create(['name' => 'Root '.$i]);
    }

    $results = concurrencyRace($this->env, function (int $i) use ($roots): array {
        return ['create', (string) $roots[$i]->getKey()];
    }, CONCURRENCY_SLUG_WORKERS);

    $this->assertCount(CONCURRENCY_SLUG_WORKERS, array_filter($results, static function (string $result): bool {
        return strpos($result, 'key:') === 0;
    }));

    $slugs = Category::query()->where('name', 'Child')->pluck('slug')->all();
    $this->assertCount(CONCURRENCY_SLUG_WORKERS, $slugs);
    $this->assertCount(CONCURRENCY_SLUG_WORKERS, array_unique($slugs));
});

test('simultaneous attachments make one link', function () {
    $post = Post::create();
    $category = Category::create(['name' => 'A']);

    $results = concurrencyRace($this->env, function () use ($post, $category): array {
        return ['attach', (string) $post->getKey(), (string) $category->getKey()];
    });

    $this->assertSame(['attached'], array_values(array_unique($results)));
    $this->assertSame(1, Categorizable::query()->count());
});

test('simultaneous primary categories leave one primary', function () {
    $post = Post::create();
    $categories = [];

    for ($i = 0; $i < CONCURRENCY_WORKERS; $i++) {
        $categories[] = Category::create(['name' => 'C'.$i]);
    }

    concurrencyRace($this->env, function (int $i) use ($post, $categories): array {
        return ['primary', (string) $post->getKey(), (string) $categories[$i]->getKey()];
    });

    $this->assertSame(CONCURRENCY_WORKERS, Categorizable::query()->count());
    $this->assertSame(1, Categorizable::query()->where('is_primary', true)->count());
    $this->assertNotNull($post->primaryCategory());
});
