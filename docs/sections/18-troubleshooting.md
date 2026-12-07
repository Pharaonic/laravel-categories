## Troubleshooting

### "The table [categories] already exists"

The migrations never run over an existing table. Rename the old table (see the [Upgrade Guide](#upgrade-guide)), or publish the configuration and set other names under `tables` before migrating.

### "The category has children"

`children_on_delete` is `restrict`. Move or delete the children first, or set it to `cascade` or `reparent`.

### "A category and its parent must be of the same type"

A tree lives within one type. Create the child without a type (it takes its parent's), or choose a parent of the same type.

### "A category must be a Category model or a key"

Categories are given as models or keys, never as names. Look the category up first: `Category::findBySlug('phones')`, or `Category::ofType('product')->where('name', 'Phones')->first()`.

### "The categories changed while this operation ran"

A `RetryableWriteException` inside your own transaction: another request changed the same rows. Retry your transaction (see [Integrity and Concurrency](#integrity-and-concurrency)).

### The closure table is out of step

Rows were changed without the model, for example by SQL or `Category::query()->update(['parent_id' => ...])`. Run `php artisan categories:repair` and then `--apply`.

### Links of deleted models remain

They come from mass deletes (`Product::query()->delete()`) or from a soft delete with `cleanup_on_soft_delete` off. `categories:repair --apply` deletes the links of models that no longer exist.

### The morph type is too long

`categorizable_type` holds up to 191 characters. Register a short alias with `Relation::morphMap()`.
