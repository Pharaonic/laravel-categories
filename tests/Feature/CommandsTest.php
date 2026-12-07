<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Categories\Models\Categorizable;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\TestCase;

class CommandsTest extends TestCase
{
    public function test_a_healthy_tree_needs_no_repair(): void
    {
        $root = Category::create(['name' => 'Root']);
        Category::create(['name' => 'Child', 'parent_id' => $root->getKey()]);

        $this->artisan('categories:repair')
            ->expectsOutput('Dry run: nothing is changed. Run again with --apply to apply.')
            ->expectsOutput('0 closure rows are missing and 0 are wrong; they would be fixed.')
            ->assertExitCode(0);
    }

    public function test_a_broken_closure_is_reported_then_rebuilt(): void
    {
        $root = Category::create(['name' => 'Root']);
        $child = Category::create(['name' => 'Child', 'parent_id' => $root->getKey()]);
        $leaf = Category::create(['name' => 'Leaf', 'parent_id' => $child->getKey()]);
        $other = Category::create(['name' => 'Other']);

        // Changed behind the package's back: the closure no longer matches.
        DB::table('categories')->where('id', $child->getKey())->update(['parent_id' => $other->getKey()]);
        DB::table('category_closure')->where('descendant_id', $leaf->getKey())->where('depth', 0)->delete();
        $before = DB::table('category_closure')->orderBy('ancestor_id')->orderBy('descendant_id')->get()->toJson();

        $this->artisan('categories:repair')
            ->expectsOutput('3 closure rows are missing and 2 are wrong; they would be fixed.')
            ->assertExitCode(0);
        $this->assertSame($before, DB::table('category_closure')->orderBy('ancestor_id')->orderBy('descendant_id')->get()->toJson());

        $this->artisan('categories:repair', ['--apply' => true])
            ->expectsOutput('Added 3 missing closure rows and deleted 2 wrong ones.')
            ->assertExitCode(0);

        $this->assertSame(['Other', 'Child'], $leaf->fresh()->ancestors->pluck('name')->all());
        $this->assertSame([], $root->fresh()->descendants->all());
        $this->artisan('categories:repair')
            ->expectsOutput('0 closure rows are missing and 0 are wrong; they would be fixed.')
            ->assertExitCode(0);
    }

    public function test_a_looping_parent_chain_is_reported_and_left_alone(): void
    {
        $a = Category::create(['name' => 'A']);
        $b = Category::create(['name' => 'B', 'parent_id' => $a->getKey()]);
        Category::create(['name' => 'C', 'parent_id' => $b->getKey()]);
        DB::table('categories')->where('id', $a->getKey())->update(['parent_id' => $b->getKey()]);
        $rows = DB::table('category_closure')->count();

        $this->artisan('categories:repair', ['--apply' => true])
            ->expectsOutput('The categories ['.$a->getKey().', '.$b->getKey().', 3] have a parent chain that loops: fix their parent_id by hand, then run the command again.')
            ->assertExitCode(1);

        $this->assertSame($rows, DB::table('category_closure')->count());
    }

    public function test_links_of_missing_models_are_deleted(): void
    {
        $category = Category::create(['name' => 'A']);
        $kept = Post::create();
        $gone = Post::create();
        $kept->attachCategory($category);
        $gone->attachCategory($category);
        Post::query()->whereKey($gone->getKey())->delete();
        DB::table('categorizables')->insert(['category_id' => $category->getKey(), 'categorizable_type' => 'Missing\\Model', 'categorizable_id' => 1, 'position' => 1]);

        $this->artisan('categories:repair')
            ->expectsOutput('Skipped the links of [Missing\\Model]: it is not a model class or morph alias.')
            ->expectsOutput('1 links of missing ['.Post::class.'] models would be deleted.')
            ->assertExitCode(0);
        $this->assertSame(3, Categorizable::query()->count());

        $this->artisan('categories:repair', ['--apply' => true])
            ->expectsOutput('Deleted 1 links of missing ['.Post::class.'] models.')
            ->assertExitCode(0);
        $this->assertSame(2, Categorizable::query()->count());
    }

    public function test_the_command_output_follows_the_locale(): void
    {
        app()->setLocale('ar');

        $this->artisan('categories:repair')
            ->expectsOutput('تشغيل تجريبي: لن يتغير شيء. أعد التشغيل مع --apply للتطبيق.')
            ->assertExitCode(0);
    }
}
