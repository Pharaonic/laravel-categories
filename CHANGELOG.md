# Changelog

All notable changes to this project are documented here.

## 13.0.3 - 2026-12-07

### Fixed

- A crowd of more than about 25 writers creating categories with the same name at the same moment could still fail with a slug conflict. A slug conflict now runs again as long as another writer saved in between (up to 200 runs, a guard against a runaway loop).
- A slug refused twice is not a race (for example with Sluggable set not to make slugs unique): the database error now reaches the caller at once instead of a "changed at the same time" error after every retry.

## 13.0.2 - 2026-12-07

### Fixed

- Many writers creating categories with the same name at the same moment could fail with a slug conflict: each round of retries lets only one of them through, and five rounds were not enough. A slug taken by another writer now has its own, larger retry budget, with a wider random pause so the writers stop picking the same next slug.

## 13.0.1 - 2026-12-07

### Fixed

- The package page on pharaonic.dev has a shorter title and descriptions that lead with what the package does, and no longer shows the download count.

## 13.0.0 - 2026-12-07

First release of the Laravel 13 line, built from 12.0.0.

### Compatibility

- Laravel 13 on PHP 8.3, 8.4, 8.5 and 8.6. PHP 8.2 is no longer supported on this line.
- The same API and behavior as 12.0.0.
- Laravel Boost 2 installs the guideline and the `categories-development` skill.

## 12.0.0 - 2026-12-07

First release of the Laravel 12 line, built from 11.0.0.

### Compatibility

- Laravel 12 on PHP 8.2, 8.3, 8.4 and 8.5.
- The same API and behavior as 11.0.0.
- Laravel Boost 2 installs the guideline and the `categories-development` skill.

## 11.0.0 - 2026-12-07

First release of the Laravel 11 line, built from 10.0.0.

### Compatibility

- Laravel 11 on PHP 8.2, 8.3 and 8.4. PHP 8.1 is no longer supported on this line.
- The same API and behavior as 10.0.0.
- Boost 2 (Laravel 11.45.3 and later) installs both the guideline and the `categories-development` skill.

## 10.0.0 - 2026-12-07

First release of the Laravel 10 line, built from 9.0.0.

### Compatibility

- Laravel 10 on PHP 8.1, 8.2 and 8.3. PHP 8.0 is no longer supported on this line.
- The same API and behavior as 9.0.0.

### Added

- Laravel Boost resources: a `resources/boost/guidelines/core.blade.php` guideline, installed by `php artisan boost:install` with Boost 1 on Laravel 10.49 and later, and a `categories-development` skill, a Boost 2 addition that Laravel 10 does not install. The docs have an AI Ready section.

## 9.0.0 - 2026-12-07

First release of the Laravel 9 line, built from 8.0.0.

### Compatibility

- Laravel 9 on PHP 8.0, 8.1 and 8.2.
- The same API and behavior as 8.0.0.

## 8.0.0 - 2026-12-07

First release of the Laravel 8 line, built from 7.0.0.

### Compatibility

- Laravel 8.75+ on PHP 8.0 and 8.1.
- The same API and behavior as 7.0.0.
- Under Laravel Octane, each request and job gets its own transaction tracker for the events (`scoped()`, from Laravel 8).

## 7.0.0 - 2026-12-07

First release of the Laravel 7 line, built from 6.0.0.

### Compatibility

- Laravel 7.30+ on PHP 8.0.
- The same API and behavior as 6.0.0.

## 6.0.0 - 2026-12-07

### Added

- First release of `pharaonic/laravel-categories`, the successor of `pharaonic/laravel-categorizable`, for Laravel 6 on PHP 8.0.
- `Category` model: typed and untyped categories, a parent, a position among siblings, a description, and a slug from Laravel Sluggable; names and descriptions translated through Laravel Translatable with a custom model.
- A closure-table tree: `parent()`, `children()`, `ancestors()`, `descendants()`, `isDescendantOf()`, `moveTo()`, `Category::tree()` and `subtree()` in one query, `Category::reorder()`, and the `ofType`, `roots` and `ordered` scopes. Cycles, parents of another type and missing parents are refused (`CategoryTreeException`).
- `children_on_delete`: refuse to delete a category with children (`restrict`, the default), delete the whole subtree (`cascade`), or move the children up (`reparent`).
- `HasCategories` for any Eloquent model: attach, detach, sync and clear categories given as models or keys; `hasCategory()`, `hasAnyCategories()` and `hasAllCategories()`, optionally including the categories below; per-model order; one primary category per model, enforced by a unique index; the `withAnyCategories`, `withAllCategories`, `withoutCategories`, `withoutAnyCategories` and `withCategoriesCount` scopes.
- Integer, UUID and ULID category keys; integer, UUID, ULID and string keys for categorized models.
- Events dispatched after the transaction commits: `CategoryCreated`, `CategoryMoved`, `CategoryDeleted`, `CategoriesAttached`, `CategoriesDetached`, `CategoriesSynced` and `PrimaryCategoryChanged`.
- `categories:repair`, which rebuilds the closure table from `parent_id` and deletes the links of missing models; a dry run unless `--apply` is given.
- English and Arabic messages.
