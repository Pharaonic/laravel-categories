<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Categories\Exceptions\CategoryTreeException;
use Pharaonic\Laravel\Categories\Models\Category;

/**
 * @param  list<string>  $names
 * @return list<Category>
 */
function treeChain(array $names): array
{
    $parent = null;
    $chain = [];

    foreach ($names as $name) {
        $parent = Category::create(['name' => $name, 'parent_id' => $parent === null ? null : $parent->getKey()]);
        $chain[] = $parent;
    }

    return $chain;
}

/**
 * The closure rows of a category: [ancestor key, depth], the nearest first.
 *
 * @return list<array{0: int|string, 1: int}>
 */
function treeClosureOf(Category $category): array
{
    return DB::table('category_closure')
        ->where('descendant_id', $category->getKey())
        ->orderBy('depth')
        ->get()
        ->map(static function ($row): array {
            return [is_numeric($row->ancestor_id) ? (int) $row->ancestor_id : $row->ancestor_id, (int) $row->depth];
        })
        ->all();
}

dataset('invalidAttributes', function () {
    yield 'empty name' => [['name' => '   ']];
    yield 'long name' => [['name' => str_repeat('a', 256)]];
    yield 'empty type' => [['name' => 'A', 'type' => '']];
    yield 'any type' => [['name' => 'A', 'type' => '*']];
    yield 'padded type' => [['name' => 'A', 'type' => ' product']];
    yield 'long type' => [['name' => 'A', 'type' => str_repeat('t', 65)]];
    yield 'invalid parent key' => [['name' => 'A', 'parent_id' => 'one']];
});

test('a category has a slug a type and a position', function () {
    $category = Category::create(['name' => '  Home Appliances ', 'description' => 'Large and small.']);

    $this->assertSame('Home Appliances', $category->name);
    $this->assertSame('home-appliances', $category->slug);
    $this->assertNull($category->type);
    $this->assertNull($category->parent_id);
    $this->assertSame(1, $category->position);
    $this->assertSame('Large and small.', $category->fresh()->description);
    $this->assertSame([[$category->getKey(), 0]], treeClosureOf($category));
});

test('children inherit the type of their parent', function () {
    $shop = Category::create(['name' => 'Electronics', 'type' => 'product']);
    $phones = Category::create(['name' => 'Phones', 'parent_id' => $shop->getKey()]);

    $this->assertSame('product', $phones->type);
    $this->assertSame('product', $phones->fresh()->type);
});

test('the closure holds every ancestor with its distance', function () {
    [$a, $b, $c] = treeChain(['A', 'B', 'C']);

    $this->assertSame([[$c->getKey(), 0], [$b->getKey(), 1], [$a->getKey(), 2]], treeClosureOf($c));
    $this->assertSame(['A', 'B'], $c->ancestors->pluck('name')->all());
    $this->assertSame(['B', 'C'], $a->descendants->pluck('name')->all());
    $this->assertSame(['B'], $a->children->pluck('name')->all());
    $this->assertSame('B', $c->parent->name);
    $this->assertTrue($c->isDescendantOf($a));
    $this->assertFalse($a->isDescendantOf($c));
    $this->assertFalse($a->isDescendantOf($a));
});

test('ancestors and descendants eager load', function () {
    [$a, , $c] = treeChain(['A', 'B', 'C']);
    Category::create(['name' => 'D', 'parent_id' => $a->getKey()]);

    $categories = Category::with(['ancestors', 'descendants'])->orderBy('id')->get();

    $this->assertSame(['B', 'D', 'C'], $categories[0]->descendants->pluck('name')->all());
    $this->assertSame(['A', 'B'], $categories->firstWhere('id', $c->getKey())->ancestors->pluck('name')->all());
});

test('new siblings go last unless a position is given', function () {
    $root = Category::create(['name' => 'Root']);
    $first = Category::create(['name' => 'Zeta', 'parent_id' => $root->getKey()]);
    $second = Category::create(['name' => 'Alpha', 'parent_id' => $root->getKey()]);
    $pinned = Category::create(['name' => 'Pinned', 'parent_id' => $root->getKey(), 'position' => 0]);

    $this->assertSame(1, $first->position);
    $this->assertSame(2, $second->position);
    $this->assertSame(['Pinned', 'Zeta', 'Alpha'], $root->children->pluck('name')->all());
    $this->assertSame(['Pinned', 'Zeta', 'Alpha'], Category::query()->where('parent_id', $root->getKey())->ordered()->pluck('name')->all());
});

test('roots and types scopes', function () {
    $product = Category::create(['name' => 'Product root', 'type' => 'product']);
    Category::create(['name' => 'Child', 'parent_id' => $product->getKey()]);
    Category::create(['name' => 'Untyped root']);

    $this->assertSame(['Product root', 'Untyped root'], Category::roots()->ordered()->pluck('name')->sort()->values()->all());
    $this->assertSame(['Product root', 'Child'], Category::ofType('product')->orderBy('id')->pluck('name')->all());
    $this->assertSame(['Untyped root'], Category::ofType(null)->pluck('name')->all());
    $this->assertSame(3, Category::ofType(Category::ANY_TYPE)->count());
});

test('moving a subtree rewrites its closure', function () {
    [$a, $b, $c] = treeChain(['A', 'B', 'C']);
    $x = Category::create(['name' => 'X']);

    $b->moveTo($x);

    $this->assertSame($x->getKey(), $b->fresh()->parent_id);
    $this->assertSame([[$c->getKey(), 0], [$b->getKey(), 1], [$x->getKey(), 2]], treeClosureOf($c));
    $this->assertSame([], $a->fresh()->descendants->all());
    $this->assertSame(['B', 'C'], $x->fresh()->descendants->pluck('name')->all());

    $b->moveTo(null);

    $this->assertNull($b->fresh()->parent_id);
    $this->assertSame([[$c->getKey(), 0], [$b->getKey(), 1]], treeClosureOf($c));
    $this->assertSame(['A', 'B', 'X'], Category::roots()->orderBy('name')->pluck('name')->all());
});

test('a category moves under a parent given by key', function () {
    [, $b, $c] = treeChain(['A', 'B', 'C']);
    $x = Category::create(['name' => 'X']);

    $b->moveTo($x->getKey());
    $this->assertSame([[$c->getKey(), 0], [$b->getKey(), 1], [$x->getKey(), 2]], treeClosureOf($c));

    $b->moveTo((string) $x->getKey(), 1);
    $this->assertSame($x->getKey(), $b->fresh()->parent_id);

    $this->expectException(CategoryTreeException::class);

    $b->moveTo(999);
});

test('changing parent id and saving is a move', function () {
    [, $b, $c] = treeChain(['A', 'B', 'C']);
    $x = Category::create(['name' => 'X']);

    $b->parent_id = $x->getKey();
    $b->save();

    $this->assertSame([[$c->getKey(), 0], [$b->getKey(), 1], [$x->getKey(), 2]], treeClosureOf($c));
    $this->assertSame(1, $b->fresh()->position);
});

test('move to a position', function () {
    $root = Category::create(['name' => 'Root']);

    foreach (['One', 'Two', 'Three'] as $name) {
        Category::create(['name' => $name, 'parent_id' => $root->getKey()]);
    }

    $moved = Category::create(['name' => 'Moved']);
    $moved->moveTo($root, 2);

    $this->assertSame(['One', 'Moved', 'Two', 'Three'], $root->fresh()->children->pluck('name')->all());
    $this->assertSame([1, 2, 3, 4], $root->fresh()->children->pluck('position')->all());
    $this->assertSame(2, $moved->position);

    // Within the same parent, the position alone changes.
    $moved->moveTo($root, 99);
    $this->assertSame(['One', 'Two', 'Three', 'Moved'], $root->fresh()->children->pluck('name')->all());

    $moved->moveTo($root, 1);
    $this->assertSame(['Moved', 'One', 'Two', 'Three'], $root->fresh()->children->pluck('name')->all());
});

test('a position below one is refused', function () {
    $category = Category::create(['name' => 'A']);

    $this->expectException(InvalidArgumentException::class);

    $category->moveTo(null, 0);
});

test('a category cannot move under itself or below itself', function () {
    [$a, , $c] = treeChain(['A', 'B', 'C']);

    foreach ([$a, $c] as $target) {
        try {
            $a->moveTo($target);
            $this->fail('The move was not refused.');
        } catch (CategoryTreeException $exception) {
            $this->assertSame('A category cannot be moved under itself or one of the categories below it.', $exception->getMessage());
        }
    }

    $this->assertNull($a->parent_id);
    $this->assertFalse($a->isDirty());
    $this->assertSame([[$a->getKey(), 0]], treeClosureOf($a));
});

test('a parent of another type is refused', function () {
    $product = Category::create(['name' => 'Product', 'type' => 'product']);

    $this->expectException(CategoryTreeException::class);
    $this->expectExceptionMessage('same type');

    Category::create(['name' => 'Post category', 'type' => 'post', 'parent_id' => $product->getKey()]);
});

test('a missing parent is refused and nothing is written', function () {
    try {
        Category::create(['name' => 'Orphan', 'parent_id' => 999]);
        $this->fail('The parent was not refused.');
    } catch (CategoryTreeException $exception) {
        $this->assertStringContainsString('[999]', $exception->getMessage());
    }

    $this->assertSame(0, Category::query()->count());
    $this->assertSame(0, DB::table('category_closure')->count());
});

test('a failed save leaves the model as it was', function () {
    [$a, $b] = treeChain(['A', 'B']);
    $other = Category::create(['name' => 'Other', 'type' => 'other']);

    $b->parent_id = $other->getKey();

    try {
        $b->save();
        $this->fail('The move was not refused.');
    } catch (CategoryTreeException $exception) {
        $this->assertTrue($b->isDirty('parent_id'));
    }

    $b->parent_id = $a->getKey();
    $this->assertFalse($b->isDirty());
    $this->assertSame($a->getKey(), $b->fresh()->parent_id);
});

test('the type of a saved category cannot change', function () {
    $category = Category::create(['name' => 'A', 'type' => 'product']);
    $category->type = 'post';

    $this->expectException(LogicException::class);

    $category->save();
});

/**
 * @param  array<string, mixed>  $attributes
 */
test('invalid attributes are refused', function (array $attributes) {
    $this->expectException(InvalidArgumentException::class);

    Category::create($attributes);
})->with('invalidAttributes');

test('the tree is read in one query', function () {
    $electronics = Category::create(['name' => 'Electronics', 'type' => 'product']);
    $phones = Category::create(['name' => 'Phones', 'parent_id' => $electronics->getKey()]);
    Category::create(['name' => 'Cases', 'parent_id' => $phones->getKey()]);
    Category::create(['name' => 'Laptops', 'parent_id' => $electronics->getKey()]);
    Category::create(['name' => 'Books', 'type' => 'product']);
    Category::create(['name' => 'News', 'type' => 'post']);

    DB::enableQueryLog();
    $tree = Category::tree('product');
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    $this->assertSame(1, $queries);
    $this->assertSame(['Electronics', 'Books'], $tree->pluck('name')->all());
    $this->assertSame(['Phones', 'Laptops'], $tree[0]->children->pluck('name')->all());
    $this->assertSame(['Cases'], $tree[0]->children[0]->children->pluck('name')->all());
    $this->assertSame([], $tree[1]->children->all());

    $this->assertCount(3, Category::tree());
});

test('the subtree of a category is read in one query', function () {
    $electronics = Category::create(['name' => 'Electronics']);
    $phones = Category::create(['name' => 'Phones', 'parent_id' => $electronics->getKey()]);
    Category::create(['name' => 'Cases', 'parent_id' => $phones->getKey()]);
    Category::create(['name' => 'Chargers', 'parent_id' => $phones->getKey()]);
    Category::create(['name' => 'Laptops', 'parent_id' => $electronics->getKey()]);

    DB::enableQueryLog();
    $this->assertSame($electronics, $electronics->subtree());
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    $this->assertSame(1, $queries);
    $this->assertSame(['Phones', 'Laptops'], $electronics->children->pluck('name')->all());
    $this->assertSame(['Cases', 'Chargers'], $electronics->children[0]->children->pluck('name')->all());
    $this->assertSame([], $electronics->children[1]->children->all());

    $leaf = Category::query()->where('name', 'Cases')->firstOrFail();
    $this->assertSame([], $leaf->subtree()->children->all());

    $this->expectException(InvalidArgumentException::class);

    (new Category(['name' => 'Unsaved']))->subtree();
});

test('siblings are reordered', function () {
    $root = Category::create(['name' => 'Root']);
    $one = Category::create(['name' => 'One', 'parent_id' => $root->getKey()]);
    $two = Category::create(['name' => 'Two', 'parent_id' => $root->getKey()]);
    $three = Category::create(['name' => 'Three', 'parent_id' => $root->getKey()]);

    Category::reorder([$three, (string) $one->getKey()]);

    $this->assertSame(['Three', 'One', 'Two'], $root->children->pluck('name')->all());
    $this->assertSame([1, 2, 3], $root->children->pluck('position')->all());

    $this->expectException(CategoryTreeException::class);

    Category::reorder([$two, $root]);
});

test('roots are reordered', function () {
    $a = Category::create(['name' => 'A']);
    $b = Category::create(['name' => 'B']);

    Category::reorder([$b->getKey(), $a->getKey()]);

    $this->assertSame(['B', 'A'], Category::roots()->ordered()->pluck('name')->all());
});
