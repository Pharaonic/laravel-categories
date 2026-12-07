## Deleting Categories

Deleting a category deletes its links to models and its closure rows with it. What happens to its children is up to `children_on_delete`:

| Policy | Deleting a category with children |
| --- | --- |
| `restrict` (default) | Is refused with `CategoryTreeException`: delete or move the children first |
| `cascade` | Deletes every category below it too, the deepest first, with their links |
| `reparent` | Moves its children to its parent (after the children already there), or makes them roots |

```php title="config/pharaonic/categories.php"
'children_on_delete' => 'reparent',
```

```php title="Example"
use Pharaonic\Laravel\Categories\Exceptions\CategoryTreeException;

try {
    $electronics->delete();
} catch (CategoryTreeException $exception) {
    // restrict: Electronics still has children
}
```

- The delete runs in one transaction: a failure leaves the whole tree as it was.
- `cascade` dispatches `CategoryDeleted` for every deleted category, the deepest first; `reparent` dispatches `CategoryMoved` for every moved child.
- A `deleting` model listener that returns `false` cancels the whole delete, including the children already handled, and `delete()` returns `false`.
- Deleting a category that another request deleted first returns `false`.

:::warning Mass deletes
`Category::query()->where(...)->delete()` bypasses the model: no policy, no closure update and no events, and the database refuses to delete a parent before its children. Delete categories one by one through the model. If rows were changed outside the package, run [`categories:repair`](#commands).
:::
