## Commands

### categories:repair

The package keeps the closure table in step with `parent_id`. When rows were changed outside the package (SQL, mass updates, an import), the command rebuilds it, and deletes the links of models that no longer exist (mass deletes fire no model events):

```bash title="Terminal" no-line-numbers
php artisan categories:repair           # report only
php artisan categories:repair --apply   # repair
```

```text title="Output" no-copy no-line-numbers
Dry run: nothing is changed. Run again with --apply to apply.
2 closure rows are missing and 1 are wrong; they would be fixed.
3 links of missing [App\Models\Product] models would be deleted.
```

- Without `--apply` nothing changes.
- A parent chain that loops (A under B under A) is reported and left alone, because only you can tell which parent is wrong. The command then exits with 1; otherwise it exits with 0.
- Links of a type that is not a model class or morph alias, or whose table is on another connection, are skipped with a warning.
- The closure check reads every category and closure row into memory; with `--apply` it locks them while it runs.
