:::badges
- Laravel Package {color=blue}
- {release.label} {color=green}
- {package.license} License {color=purple}
- AI Ready {color=violet}
:::

# Categories

Hierarchical categories for any Eloquent model. Add the `HasCategories` trait to a model, build a tree of `Category` models, and attach, detach and sync categories by model or by key. A closure table stores every ancestor of every category, so breadcrumbs, subtrees and "products anywhere under Electronics" are each one query. The database and row locks keep the tree free of cycles and orphans, even when requests race.

:::features
### Closure-Table Tree {icon="folder"}
Ancestors, descendants and the whole tree are each read in one query.

### Moves and Order {icon="switch"}
Move a subtree with `moveTo()`; siblings and each model's categories keep an order.

### Safe Deletes {icon="shield-check"}
Refuse, cascade or reparent the children of a deleted category.

### Primary Category {icon="star"}
One primary category per model, enforced by a unique index.

### Subtree Queries {icon="search"}
Scopes and checks that also match every category below the ones given.

### Typed and Translated {icon="translate"}
One tree per type, and translated names through a custom model.

### Events After Commit {icon="bolt"}
Every change dispatches its event once the transaction commits.

### Any Key Type {icon="database"}
Integer, UUID or ULID keys for categories and for categorized models.

### AI Ready {icon="bot"}
Laravel Boost guideline and skill included, so php artisan boost:install teaches your coding agent the package.
:::

:::success AI Ready
Laravel Categories ships Laravel Boost resources: a guideline loaded in every session, which Boost 1 installs on Laravel 10, and a `categories-development` skill for Boost 2. Run `php artisan boost:install` and Claude Code, Cursor, Codex, Copilot or Gemini CLI write correct category code. See [AI Ready](#ai-ready).
:::

:::info Quick Tip
A category is given as a `Category` model or its key, never as a name. Look a category up by slug with `Category::findBySlug('phones')` first.
:::
