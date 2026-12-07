<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Pharaonic\Laravel\Categories\Exceptions\CategoryTreeException;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\TestCase;

class TreeTest extends TestCase
{
    public function test_a_category_has_a_slug_a_type_and_a_position(): void
    {
        $category = Category::create(['name' => '  Home Appliances ', 'description' => 'Large and small.']);

        $this->assertSame('Home Appliances', $category->name);
        $this->assertSame('home-appliances', $category->slug);
        $this->assertNull($category->type);
        $this->assertNull($category->parent_id);
        $this->assertSame(1, $category->position);
        $this->assertSame('Large and small.', $category->fresh()->description);
        $this->assertSame([[$category->getKey(), 0]], $this->closureOf($category));
    }

    public function test_children_inherit_the_type_of_their_parent(): void
    {
        $shop = Category::create(['name' => 'Electronics', 'type' => 'product']);
        $phones = Category::create(['name' => 'Phones', 'parent_id' => $shop->getKey()]);

        $this->assertSame('product', $phones->type);
        $this->assertSame('product', $phones->fresh()->type);
    }

    public function test_the_closure_holds_every_ancestor_with_its_distance(): void
    {
        [$a, $b, $c] = $this->chain(['A', 'B', 'C']);

        $this->assertSame([[$c->getKey(), 0], [$b->getKey(), 1], [$a->getKey(), 2]], $this->closureOf($c));
        $this->assertSame(['A', 'B'], $c->ancestors->pluck('name')->all());
        $this->assertSame(['B', 'C'], $a->descendants->pluck('name')->all());
        $this->assertSame(['B'], $a->children->pluck('name')->all());
        $this->assertSame('B', $c->parent->name);
        $this->assertTrue($c->isDescendantOf($a));
        $this->assertFalse($a->isDescendantOf($c));
        $this->assertFalse($a->isDescendantOf($a));
    }

    public function test_ancestors_and_descendants_eager_load(): void
    {
        [$a, , $c] = $this->chain(['A', 'B', 'C']);
        Category::create(['name' => 'D', 'parent_id' => $a->getKey()]);

        $categories = Category::with(['ancestors', 'descendants'])->orderBy('id')->get();

        $this->assertSame(['B', 'D', 'C'], $categories[0]->descendants->pluck('name')->all());
        $this->assertSame(['A', 'B'], $categories->firstWhere('id', $c->getKey())->ancestors->pluck('name')->all());
    }

    public function test_new_siblings_go_last_unless_a_position_is_given(): void
    {
        $root = Category::create(['name' => 'Root']);
        $first = Category::create(['name' => 'Zeta', 'parent_id' => $root->getKey()]);
        $second = Category::create(['name' => 'Alpha', 'parent_id' => $root->getKey()]);
        $pinned = Category::create(['name' => 'Pinned', 'parent_id' => $root->getKey(), 'position' => 0]);

        $this->assertSame(1, $first->position);
        $this->assertSame(2, $second->position);
        $this->assertSame(['Pinned', 'Zeta', 'Alpha'], $root->children->pluck('name')->all());
        $this->assertSame(['Pinned', 'Zeta', 'Alpha'], Category::query()->where('parent_id', $root->getKey())->ordered()->pluck('name')->all());
    }

    public function test_roots_and_types_scopes(): void
    {
        $product = Category::create(['name' => 'Product root', 'type' => 'product']);
        Category::create(['name' => 'Child', 'parent_id' => $product->getKey()]);
        Category::create(['name' => 'Untyped root']);

        $this->assertSame(['Product root', 'Untyped root'], Category::roots()->ordered()->pluck('name')->sort()->values()->all());
        $this->assertSame(['Product root', 'Child'], Category::ofType('product')->orderBy('id')->pluck('name')->all());
        $this->assertSame(['Untyped root'], Category::ofType(null)->pluck('name')->all());
        $this->assertSame(3, Category::ofType(Category::ANY_TYPE)->count());
    }

    public function test_moving_a_subtree_rewrites_its_closure(): void
    {
        [$a, $b, $c] = $this->chain(['A', 'B', 'C']);
        $x = Category::create(['name' => 'X']);

        $b->moveTo($x);

        $this->assertSame($x->getKey(), $b->fresh()->parent_id);
        $this->assertSame([[$c->getKey(), 0], [$b->getKey(), 1], [$x->getKey(), 2]], $this->closureOf($c));
        $this->assertSame([], $a->fresh()->descendants->all());
        $this->assertSame(['B', 'C'], $x->fresh()->descendants->pluck('name')->all());

        $b->moveTo(null);

        $this->assertNull($b->fresh()->parent_id);
        $this->assertSame([[$c->getKey(), 0], [$b->getKey(), 1]], $this->closureOf($c));
        $this->assertSame(['A', 'B', 'X'], Category::roots()->orderBy('name')->pluck('name')->all());
    }

    public function test_a_category_moves_under_a_parent_given_by_key(): void
    {
        [, $b, $c] = $this->chain(['A', 'B', 'C']);
        $x = Category::create(['name' => 'X']);

        $b->moveTo($x->getKey());
        $this->assertSame([[$c->getKey(), 0], [$b->getKey(), 1], [$x->getKey(), 2]], $this->closureOf($c));

        $b->moveTo((string) $x->getKey(), 1);
        $this->assertSame($x->getKey(), $b->fresh()->parent_id);

        $this->expectException(CategoryTreeException::class);

        $b->moveTo(999);
    }

    public function test_changing_parent_id_and_saving_is_a_move(): void
    {
        [, $b, $c] = $this->chain(['A', 'B', 'C']);
        $x = Category::create(['name' => 'X']);

        $b->parent_id = $x->getKey();
        $b->save();

        $this->assertSame([[$c->getKey(), 0], [$b->getKey(), 1], [$x->getKey(), 2]], $this->closureOf($c));
        $this->assertSame(1, $b->fresh()->position);
    }

    public function test_move_to_a_position(): void
    {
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
    }

    public function test_a_position_below_one_is_refused(): void
    {
        $category = Category::create(['name' => 'A']);

        $this->expectException(InvalidArgumentException::class);

        $category->moveTo(null, 0);
    }

    public function test_a_category_cannot_move_under_itself_or_below_itself(): void
    {
        [$a, , $c] = $this->chain(['A', 'B', 'C']);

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
        $this->assertSame([[$a->getKey(), 0]], $this->closureOf($a));
    }

    public function test_a_parent_of_another_type_is_refused(): void
    {
        $product = Category::create(['name' => 'Product', 'type' => 'product']);

        $this->expectException(CategoryTreeException::class);
        $this->expectExceptionMessage('same type');

        Category::create(['name' => 'Post category', 'type' => 'post', 'parent_id' => $product->getKey()]);
    }

    public function test_a_missing_parent_is_refused_and_nothing_is_written(): void
    {
        try {
            Category::create(['name' => 'Orphan', 'parent_id' => 999]);
            $this->fail('The parent was not refused.');
        } catch (CategoryTreeException $exception) {
            $this->assertStringContainsString('[999]', $exception->getMessage());
        }

        $this->assertSame(0, Category::query()->count());
        $this->assertSame(0, DB::table('category_closure')->count());
    }

    public function test_a_failed_save_leaves_the_model_as_it_was(): void
    {
        [$a, $b] = $this->chain(['A', 'B']);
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
    }

    public function test_the_type_of_a_saved_category_cannot_change(): void
    {
        $category = Category::create(['name' => 'A', 'type' => 'product']);
        $category->type = 'post';

        $this->expectException(LogicException::class);

        $category->save();
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>}>
     */
    public function invalidAttributes(): iterable
    {
        yield 'empty name' => [['name' => '   ']];
        yield 'long name' => [['name' => str_repeat('a', 256)]];
        yield 'empty type' => [['name' => 'A', 'type' => '']];
        yield 'any type' => [['name' => 'A', 'type' => '*']];
        yield 'padded type' => [['name' => 'A', 'type' => ' product']];
        yield 'long type' => [['name' => 'A', 'type' => str_repeat('t', 65)]];
        yield 'invalid parent key' => [['name' => 'A', 'parent_id' => 'one']];
    }

    /**
     * @dataProvider invalidAttributes
     *
     * @param  array<string, mixed>  $attributes
     */
    public function test_invalid_attributes_are_refused(array $attributes): void
    {
        $this->expectException(InvalidArgumentException::class);

        Category::create($attributes);
    }

    public function test_the_tree_is_read_in_one_query(): void
    {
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
    }

    public function test_the_subtree_of_a_category_is_read_in_one_query(): void
    {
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
    }

    public function test_siblings_are_reordered(): void
    {
        $root = Category::create(['name' => 'Root']);
        $one = Category::create(['name' => 'One', 'parent_id' => $root->getKey()]);
        $two = Category::create(['name' => 'Two', 'parent_id' => $root->getKey()]);
        $three = Category::create(['name' => 'Three', 'parent_id' => $root->getKey()]);

        Category::reorder([$three, (string) $one->getKey()]);

        $this->assertSame(['Three', 'One', 'Two'], $root->children->pluck('name')->all());
        $this->assertSame([1, 2, 3], $root->children->pluck('position')->all());

        $this->expectException(CategoryTreeException::class);

        Category::reorder([$two, $root]);
    }

    public function test_roots_are_reordered(): void
    {
        $a = Category::create(['name' => 'A']);
        $b = Category::create(['name' => 'B']);

        Category::reorder([$b->getKey(), $a->getKey()]);

        $this->assertSame(['B', 'A'], Category::roots()->ordered()->pluck('name')->all());
    }

    /**
     * @param  list<string>  $names
     * @return list<Category>
     */
    private function chain(array $names): array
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
    private function closureOf(Category $category): array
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
}
