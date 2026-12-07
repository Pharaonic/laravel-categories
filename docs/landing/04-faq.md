---
view: components.home.faq
badge: FAQ
title: "{package.name}"
highlight: Questions
subtitle: "Quick answers about installing and using {package.name}."
---

## What is {package.name}?

{card.description} It's a free, open-source {technology.name} package by Pharaonic.

## How do I install {package.name}?

Run `composer require {package.composer}` in your project's root directory, then `php artisan migrate`.

## What does {package.name} require?

The latest release requires {package.requiresText}.

## Why a closure table and not nested sets?

A closure table stores every ancestor of every category, so breadcrumbs, subtrees and subtree queries are plain indexed lookups. A move rewrites only the rows of the moved subtree, while nested sets renumber half the table.

## What happens when I delete a category that has children?

By default the delete is refused. Set `children_on_delete` to `cascade` to delete the whole subtree, or to `reparent` to move the children up to the deleted category's parent.

## Can I use it with pharaonic/laravel-categorizable data?

It is a new package with its own tables, so nothing is imported for you. The upgrade guide shows how to rename the old tables and copy the categories, the hierarchy and the links.

## Is {package.name} free to use?

Yes. {package.name} is open source under the {package.license} license, so you can use it in personal and commercial projects.

## Where can I find the {package.name} documentation?

Read the [{package.name} documentation]({package.docsUrl}) for setup, configuration, and usage examples.

## How do I report a bug or contribute to {package.name}?

Open an issue or a pull request on [GitHub]({package.githubUrl}), ask in [GitHub Discussions](https://github.com/orgs/Pharaonic/discussions), or chat with us on [Discord](https://discord.gg/XQG9RhvEvf).
