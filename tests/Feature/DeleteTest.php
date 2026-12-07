<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Categories\Events\CategoryDeleted;
use Pharaonic\Laravel\Categories\Events\CategoryMoved;
use Pharaonic\Laravel\Categories\Exceptions\CategoryTreeException;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\TestCase;

class DeleteTest extends TestCase
{
    public function test_a_leaf_is_deleted_with_its_links_and_closure_rows(): void
    {
        $root = Category::create(['name' => 'Root']);
        $leaf = Category::create(['name' => 'Leaf', 'parent_id' => $root->getKey()]);
        $post = Post::create();
        $post->attachCategories([$root, $leaf]);

        $this->assertTrue($leaf->delete());

        $this->assertFalse($leaf->exists);
        $this->assertSame(['Root'], $post->fresh()->categories->pluck('name')->all());
        $this->assertSame(1, DB::table('category_closure')->count());
    }

    public function test_by_default_a_category_with_children_is_not_deleted(): void
    {
        $root = Category::create(['name' => 'Root']);
        Category::create(['name' => 'Child', 'parent_id' => $root->getKey()]);

        try {
            $root->delete();
            $this->fail('The delete was not refused.');
        } catch (CategoryTreeException $exception) {
            $this->assertStringContainsString('children_on_delete', $exception->getMessage());
        }

        $this->assertTrue($root->exists);
        $this->assertSame(2, Category::query()->count());
        $this->assertSame(3, DB::table('category_closure')->count());
    }

    public function test_cascade_deletes_the_whole_subtree(): void
    {
        config(['pharaonic.categories.children_on_delete' => 'cascade']);
        Event::fake([CategoryDeleted::class]);

        $root = Category::create(['name' => 'Root']);
        $child = Category::create(['name' => 'Child', 'parent_id' => $root->getKey()]);
        $grandchild = Category::create(['name' => 'Grandchild', 'parent_id' => $child->getKey()]);
        $kept = Category::create(['name' => 'Kept']);
        $post = Post::create();
        $post->attachCategories([$grandchild, $kept, $root]);

        $this->assertTrue($root->delete());

        $this->assertSame(['Kept'], Category::query()->pluck('name')->all());
        $this->assertSame(['Kept'], $post->fresh()->categories->pluck('name')->all());
        $this->assertSame(1, DB::table('category_closure')->count());

        $deleted = [];
        Event::assertDispatched(CategoryDeleted::class, function (CategoryDeleted $event) use (&$deleted): bool {
            $deleted[] = $event->category->name;

            return true;
        });
        $this->assertSame(['Grandchild', 'Child', 'Root'], $deleted);
    }

    public function test_reparent_moves_the_children_up(): void
    {
        config(['pharaonic.categories.children_on_delete' => 'reparent']);

        $root = Category::create(['name' => 'Root']);
        $existing = Category::create(['name' => 'Existing', 'parent_id' => $root->getKey()]);
        $middle = Category::create(['name' => 'Middle', 'parent_id' => $root->getKey()]);
        $first = Category::create(['name' => 'First', 'parent_id' => $middle->getKey()]);
        $second = Category::create(['name' => 'Second', 'parent_id' => $middle->getKey()]);
        $deep = Category::create(['name' => 'Deep', 'parent_id' => $second->getKey()]);

        Event::fake([CategoryMoved::class, CategoryDeleted::class]);

        $this->assertTrue($middle->delete());

        $this->assertSame(['Existing', 'First', 'Second'], $root->fresh()->children->pluck('name')->all());
        $this->assertSame([1, 3, 4], $root->fresh()->children->pluck('position')->all());
        $this->assertSame(['Root', 'Second'], $deep->fresh()->ancestors->pluck('name')->all());
        $this->assertSame($root->getKey(), $first->fresh()->parent_id);
        $this->assertSame(0, DB::table('category_closure')->where('ancestor_id', $middle->getKey())->orWhere('descendant_id', $middle->getKey())->count());

        Event::assertDispatchedTimes(CategoryMoved::class, 2);
        Event::assertDispatched(CategoryMoved::class, function (CategoryMoved $event) use ($middle): bool {
            return $event->category->name === 'First' && $event->previousParentKey === $middle->getKey();
        });
        Event::assertDispatchedTimes(CategoryDeleted::class, 1);

        $this->assertSame($existing->getKey(), Category::query()->where('parent_id', $root->getKey())->ordered()->value('id'));
    }

    public function test_reparent_under_a_root_makes_the_children_roots(): void
    {
        config(['pharaonic.categories.children_on_delete' => 'reparent']);

        $root = Category::create(['name' => 'Root']);
        $child = Category::create(['name' => 'Child', 'parent_id' => $root->getKey()]);

        $root->delete();

        $this->assertNull($child->fresh()->parent_id);
        $this->assertSame(1, DB::table('category_closure')->count());
    }

    public function test_a_deleting_listener_that_cancels_rolls_back_the_children(): void
    {
        config(['pharaonic.categories.children_on_delete' => 'cascade']);

        $root = Category::create(['name' => 'Root']);
        Category::create(['name' => 'Child', 'parent_id' => $root->getKey()]);

        Category::deleting(static function (Category $category): bool {
            return $category->name !== 'Root';
        });

        $this->assertFalse($root->delete());
        $this->assertTrue($root->exists);
        $this->assertSame(2, Category::query()->count());
        $this->assertSame(3, DB::table('category_closure')->count());
    }

    public function test_deleting_a_category_deleted_meanwhile_returns_false(): void
    {
        $category = Category::create(['name' => 'Gone']);
        Category::query()->whereKey($category->getKey())->delete();

        $this->assertFalse($category->delete());
    }
}
