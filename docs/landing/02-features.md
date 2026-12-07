---
view: components.packages.features
variant: compact
badge: Key Features
title: Everything a category tree needs
subtitle: Add one trait to a model, and categories nest, move and query without recursion.
items:
  - icon: folder
    title: Closure-Table Tree
    text: Ancestors, descendants and the whole tree are each read in one query.
  - icon: switch
    title: Moves and Order
    text: "`moveTo()` moves a subtree; siblings and each model's categories keep an order."
  - icon: shield-check
    title: Safe Deletes
    text: "Refuse, cascade or reparent the children of a deleted category."
  - icon: star
    title: Primary Category
    text: "One primary category per model, enforced by a unique index."
  - icon: search
    title: Subtree Queries
    text: "`withAnyCategories($electronics, true)` also matches every category below it."
  - icon: translate
    title: Typed and Translated
    text: Separate trees per type, and translated names through a custom model.
  - icon: bolt
    title: Events After Commit
    text: "Created, moved, deleted, attached, synced and primary-changed events, dispatched once the transaction commits."
  - icon: database
    title: Any Key Type
    text: "Integer, UUID or ULID category keys, and integer, UUID, ULID or string keys for categorized models."
  - icon: bot
    title: AI Ready
    text: "Ships a Laravel Boost guideline, installed by `php artisan boost:install`, so Claude Code, Cursor, Codex or Copilot know the package; the `categories-development` skill is a Boost 2 addition."
---
