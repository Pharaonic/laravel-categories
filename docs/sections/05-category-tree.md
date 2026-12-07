## The Category Tree

Each category has a `parent_id` (`null` for a root), a `position` among its siblings, a `name`, a unique `slug`, a `description` and a `type`. The closure table mirrors `parent_id`: the package keeps both in step on every create, move and delete.

### Types

A type separates trees: `product` categories and `post` categories never mix.

```php title="Example"
$news = Category::create(['name' => 'News', 'type' => 'post']);
$sport = Category::create(['name' => 'Sport', 'parent_id' => $news->id]);  // type "post", taken from the parent
$misc = Category::create(['name' => 'Misc']);                              // untyped: type is null
```

- A child always has its parent's type; a parent of another type is refused with `CategoryTreeException`.
- The type of a saved category never changes (`LogicException`).
- A type is up to 64 characters. `''` and `'*'` are refused: `null` means untyped, and `Category::ANY_TYPE` (`'*'`) means "every type" in reads, `syncCategories()` and `clearCategories()`.

### Names and slugs

`name` is required (up to `Category::NAME_LENGTH`, 255 characters) and trimmed. The slug comes from Laravel Sluggable and is unique across the whole table, so the same name in two places gets `phones` and `phones-2`. Sibling names may repeat. Find a category by slug with Sluggable's own lookups:

```php title="Example"
$phones = Category::findBySlug('phones');
$phones = Category::whereSlug('phones')->first();
```

The slug keeps its first value when the name changes (`slug.on_update` is `false`): links to it stay valid.

### Relations

| Relation | Returns |
| --- | --- |
| `parent` | The parent category, or `null` |
| `children` | The categories right below, in position order |
| `ancestors` | Every category above, the root first: a breadcrumb |
| `descendants` | Every category below, the nearest first |
| `categorizables` | The `Categorizable` links to models |
| `models(Product::class)` | The models of a class in the category |

`ancestors` and `descendants` read the closure table: one query whatever the depth, and both eager load.

```php title="Example"
$categories = Category::with('ancestors')->whereIn('id', $ids)->get();

$phones->isDescendantOf($electronics);  // true
```

### The whole tree

`Category::tree()` reads a tree in one query and sets `children` on every node, all the way down. `subtree()` does the same below one category, and returns it:

```php title="Example"
$roots = Category::tree('product');      // the product roots
$all = Category::tree();                 // every type
$untyped = Category::tree(null);         // untyped categories only

$electronics->subtree();                 // Electronics, ->children loaded at every level below
```

### Positions and moves

A new category goes after its siblings, unless you give a `position`.

```php title="Example"
$phones->moveTo($computers);       // move Phones, with everything below it, under Computers
$phones->moveTo($computers, 1);    // ... as its first child
$phones->moveTo(null);             // make it a root
$phones->moveTo($request->input('parent_id'));  // a parent key works too
$phones->moveTo($phones->parent, 3);  // the same parent: only the position changes

$phones->parent_id = $computers->id;  // setting parent_id and saving is a move too
$phones->save();

Category::reorder([$laptops, $phones]);  // siblings take positions 1, 2; the others follow
```

- A move under itself or below itself is refused with `CategoryTreeException`, and so is a parent of another type or a parent that doesn't exist.
- `reorder()` takes siblings only (same parent and type); anything else is refused with `CategoryTreeException`.
- Positions run 1, 2, 3, …; a position below 1 is refused with `InvalidArgumentException`, and one past the end puts the category last.

### Scopes

```php title="Example"
Category::ofType('product')->get();
Category::roots()->ordered()->get();   // roots, in sibling order
```

`ordered` sorts by position, then name, then key.

:::info A failed write leaves the model unchanged
When a save, move or delete fails, the transaction rolls back and the model's attributes, `exists` and dirty state go back to what they were, so you can fix the input and save again.
:::
