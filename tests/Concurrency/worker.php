<?php

declare(strict_types=1);

/*
 * One worker of ConcurrencyTest: boots the package, waits for the shared
 * start time, runs one action and prints its result on one line.
 *
 * Usage: php worker.php <action> <start time> [arguments...]
 */

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Pharaonic\Laravel\Categories\Exceptions\CategoryTreeException;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Concurrency\WorkerApplication;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;

require __DIR__.'/../../vendor/autoload.php';

$arguments = array_slice($argv, 1);
$action = (string) array_shift($arguments);
$start = (float) array_shift($arguments);

$app = (new WorkerApplication('worker'))->createApplication();
$app['config']->set('pharaonic.categories.children_on_delete', 'cascade');

if ($start > microtime(true)) {
    time_sleep_until($start);
}

try {
    switch ($action) {
        case 'move':
            $category = Category::query()->findOrFail($arguments[0]);
            $category->moveTo(Category::query()->findOrFail($arguments[1]));
            echo 'moved';

            break;
        case 'create':
            echo 'key:'.Category::create(['name' => 'Child', 'parent_id' => (int) $arguments[0]])->getKey();

            break;
        case 'delete':
            echo Category::query()->findOrFail($arguments[0])->delete() ? 'deleted' : 'not deleted';

            break;
        case 'attach':
            Post::query()->findOrFail($arguments[0])->attachCategory((int) $arguments[1]);
            echo 'attached';

            break;
        case 'primary':
            echo 'primary:'.Post::query()->findOrFail($arguments[0])->setPrimaryCategory((int) $arguments[1])?->getKey();

            break;
        default:
            throw new InvalidArgumentException('Unknown action '.$action);
    }
} catch (CategoryTreeException $exception) {
    echo 'refused';
} catch (ModelNotFoundException $exception) {
    echo 'missing';
} catch (Throwable $exception) {
    // Anything else fails the worker, so the test sees it.
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage());
    exit(1);
}
