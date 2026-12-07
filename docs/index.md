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
  description: "Hierarchical categories for any Eloquent model: a closure-table tree with moves and ordering, typed categories, one primary category per model, and queries that include the categories below."

seo:
  title: "{package.fullName} - Hierarchical Categories for Eloquent Models"
  description: "{package.name} adds a category tree to Laravel Eloquent models: a closure table for ancestors and descendants in one query, moves, sibling order, typed categories, a primary category per model and queries that include subcategories. {package.downloadsShort}+ downloads, {package.license} licensed."
  keywords: laravel categories, laravel category tree, eloquent categories, laravel nested categories, laravel closure table, laravel hierarchical categories, laravel breadcrumbs, laravel primary category, laravel categorizable, laravel boost, ai ready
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
  description: "{package.name} is a Laravel package that puts any Eloquent model in a tree of hierarchical categories kept in a closure table."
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
