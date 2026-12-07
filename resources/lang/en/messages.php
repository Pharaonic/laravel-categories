<?php

declare(strict_types=1);

return [

    'invalid_setting' => 'The setting [:setting] must be :expected.',
    'invalid_name' => 'A category name must contain at least one visible character.',
    'name_too_long' => 'A category name can have up to :max characters.',
    'invalid_description' => 'A category description must be a string or null.',
    'invalid_type' => 'A category type must be null or a non-empty string of up to :max characters other than "*"; [:type] given.',
    'immutable_type' => 'The type of a saved category cannot change.',
    'invalid_category' => 'A category must be a Category model or a key of the type [:key_type]; [:type] given.',
    'unsaved_category' => 'The category is not saved: save it before using it.',
    'invalid_position' => 'A position must be 1 or more.',
    'parent_missing' => 'The parent category [:parent] does not exist.',
    'parent_type' => 'A category and its parent must be of the same type.',
    'cycle' => 'A category cannot be moved under itself or one of the categories below it.',
    'has_children' => 'The category has children. Delete or move them first, or set pharaonic.categories.children_on_delete to cascade or reparent.',
    'not_siblings' => 'Only categories with the same parent and type can be reordered together.',
    'type_mismatch' => 'The category [:category] is not of the type [:type].',
    'concurrent_change' => 'The categories changed while this operation ran. Try again.',
    'unsaved_model' => 'The model [:model] is not saved: save it before changing its categories.',
    'type_too_long' => 'The morph type of [:model] is longer than :max characters. Register a shorter alias with Relation::morphMap().',
    'key_mismatch' => 'The key of [:model] does not fit the categorizables key type [:type] (pharaonic.categories.key_type).',
    'key_too_long' => 'The key of [:model] is longer than :max characters.',
    'invalid_model_class' => 'The class [:class] is not an Eloquent model.',
    'table_exists' => 'The table [:table] already exists, so pharaonic/laravel-categories cannot create it. Set pharaonic.categories.tables to other names, or rename the existing table.',

    'command_dry_run' => 'Dry run: nothing is changed. Run again with --apply to apply.',
    'repair_cycle' => 'The categories [:categories] have a parent chain that loops: fix their parent_id by hand, then run the command again.',
    'repair_closure_found' => ':missing closure rows are missing and :extra are wrong; they would be fixed.',
    'repair_closure_fixed' => 'Added :missing missing closure rows and deleted :extra wrong ones.',
    'repair_unknown_type' => 'Skipped the links of [:type]: it is not a model class or morph alias.',
    'repair_other_connection' => 'Skipped the links of [:type]: its table is on another connection.',
    'repair_orphans_found' => ':count links of missing [:type] models would be deleted.',
    'repair_orphans_deleted' => 'Deleted :count links of missing [:type] models.',

    'unexpected_type' => 'Expected :expected, got :actual.',
];
