---
view: components.packages.package-hero
badges:
  - label: Laravel Package
    color: blue
  - label: "{package.latestVersionLabel}"
    color: green
  - label: "{package.license} License"
    color: purple
  - label: "{package.downloadsShort}+ downloads"
    color: blue
  - label: AI Ready · Laravel Boost
    color: violet
eyebrow: "{package.name}"
title: A category tree
highlight: that stays a tree
buttons:
  - label: View Full Documentation
    href: "{card.docsUrl}"
    style: primary
    icon: arrow-right
  - label: View on GitHub
    href: "{package.githubUrl}"
    style: ghost
    external: true
install: "{card.install}"
labels:
  copy: Copy
  copied: Copied!
---

{package.name} puts any Eloquent model in a tree of categories. Breadcrumbs, subtrees and "everything in Electronics" are each one query, thanks to a closure table. Categories can move, be reordered and be deleted under a policy you choose. Each model can have one primary category. The database and row locks keep the tree free of cycles and orphans, even when requests race. It is AI ready: `php artisan boost:install` teaches your coding agent the whole package through Laravel Boost.
