---
view: components.packages.quick-look
title: A quick look
subtitle: Build a tree, categorize a product, and query a whole subtree.
file: app/Http/Controllers/ProductController.php
language: php
code: |
  $electronics = Category::create(['name' => 'Electronics', 'type' => 'product']);
  $phones = Category::create(['name' => 'Phones', 'parent_id' => $electronics->id]);

  $product->attachCategories([$phones]);
  $product->setPrimaryCategory($phones);

  $phones->ancestors;                                  // breadcrumbs: Electronics
  $product->hasCategory($electronics, true);           // true
  $products = Product::withAnyCategories([$electronics], true)->paginate();
  $menu = Category::tree('product');                   // the whole tree, one query
---
