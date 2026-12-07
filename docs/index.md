---
name: Categories

action:
  label: View on Packagist
  href: "{package.packagistUrl}"

views: components.packages

breadcrumbs:
  - label: Home
    href: route:home
  - label: Packages
    href: route:packages.index
  - label: "{technology.name} Packages"
    href: "url:/packages/{technology.slug}"
  - label: "{package.name}"

card:
  topic: database
  icon: folder
  tags: categories category tree hierarchy nested closure-table eloquent polymorphic breadcrumbs primary-category ordering translations categorizable ai-ready laravel-boost
  description: "Nested categories for any Eloquent model: breadcrumbs, subtrees and category filters in one query, moves, ordering and a primary category."

seo:
  title: "{package.fullName} - Nested Categories for Eloquent Models"
  description: "Nested categories for Laravel Eloquent models: breadcrumbs, category menus and subcategory filters in one query, plus a primary category per model."
  keywords: laravel categories, laravel nested categories, laravel subcategories, laravel category tree, eloquent categories, laravel category hierarchy, laravel breadcrumbs, laravel closure table, laravel primary category, laravel categorizable, laravel boost
  author: Pharaonic
  images:
    - "{package.cover}"
  openGraph:
    type: website
    siteName: Pharaonic
  twitter:
    card: summary_large_image

schema:
  "@type": SoftwareSourceCode
  name: "{package.name}"
  description: "{package.fullName} is a Laravel package that adds nested, typed categories to any Eloquent model, with breadcrumbs, subtrees and category filters in one query."
  image: "{package.cover}"
  codeRepository: "{package.githubUrl}"
  programmingLanguage: "{package.language}"
  runtimePlatform: "{technology.name}"
  version: "{package.version}"
  datePublished: "{package.publishedAt}"
  dateModified: "{package.updatedAt}"
  license: "https://opensource.org/licenses/{package.license}"
  isAccessibleForFree: true
  sameAs:
    - "{package.githubUrl}"
    - "{package.packagistUrl}"
  author:
    "@id": url:/#organization
  publisher:
    "@id": url:/#organization
  interactionStatistic:
    "@type": InteractionCounter
    interactionType: https://schema.org/DownloadAction
    userInteractionCount: "{package.downloads}"
---
