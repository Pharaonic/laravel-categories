## AI Ready

Laravel Categories is AI ready. It ships [Laravel Boost](https://laravel.com/docs/boost) resources, so the coding agent in your application (Claude Code, Cursor, Codex, Copilot, Gemini CLI, Junie…) knows how to use the package.

### Install

With Laravel Boost in your application, run:

```bash title="Terminal" no-line-numbers
php artisan boost:install
```

Boost finds the package's guideline and skill in `vendor/` and lists Laravel Categories among the packages to add; choose it and the agents you use. After updating the package, refresh them with:

```bash title="Terminal" no-line-numbers
php artisan boost:update
```

Requirements: Boost 2 (Laravel 11.45.3 or later, PHP 8.2+) installs the guideline and the skill; Boost 1 installs the guideline only.

### What the Agent Learns

| Resource | Loaded | Covers |
| --- | --- | --- |
| Guideline (`resources/boost/guidelines/core.blade.php`) | In every session | The trait, categories given as models or keys, types, building and reading the tree, missing keys, deletes, events, and the main writes and queries |
| Skill `categories-development` | When the agent works on categories | Every public method, the configuration, the tree, moves and order, deletes, categorizing and the primary category, scopes, events, custom and translated models, repairs, pitfalls and testing |

:::tip Keep Them Current
Add `@php artisan boost:update --ansi` to your Composer `post-update-cmd` scripts so the agent always matches the installed release.
:::
