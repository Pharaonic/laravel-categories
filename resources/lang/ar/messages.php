<?php

declare(strict_types=1);

return [

    'invalid_setting' => 'يجب أن يكون الإعداد [:setting] من النوع :expected.',
    'invalid_name' => 'يجب أن يحتوي اسم التصنيف على حرف مرئي واحد على الأقل.',
    'name_too_long' => 'يمكن أن يصل اسم التصنيف إلى :max حرفًا.',
    'invalid_description' => 'يجب أن يكون وصف التصنيف نصًا أو null.',
    'invalid_type' => 'يجب أن يكون نوع التصنيف null أو نصًا غير فارغ حتى :max حرفًا غير "*"؛ أُعطي [:type].',
    'immutable_type' => 'لا يمكن تغيير نوع التصنيف المحفوظ.',
    'invalid_category' => 'يجب أن يكون التصنيف نموذج Category أو مفتاحًا من النوع [:key_type]؛ أُعطي [:type].',
    'unsaved_category' => 'التصنيف غير محفوظ: احفظه قبل استخدامه.',
    'invalid_position' => 'يجب أن يكون الترتيب 1 أو أكثر.',
    'parent_missing' => 'التصنيف الأب [:parent] غير موجود.',
    'parent_type' => 'يجب أن يكون التصنيف وأبوه من النوع نفسه.',
    'cycle' => 'لا يمكن نقل التصنيف تحت نفسه أو تحت أحد التصنيفات التابعة له.',
    'has_children' => 'للتصنيف تصنيفات فرعية. احذفها أو انقلها أولًا، أو اضبط pharaonic.categories.children_on_delete على cascade أو reparent.',
    'not_siblings' => 'يمكن إعادة ترتيب التصنيفات معًا فقط إذا كان لها الأب نفسه والنوع نفسه.',
    'type_mismatch' => 'التصنيف [:category] ليس من النوع [:type].',
    'concurrent_change' => 'تغيّرت التصنيفات أثناء تنفيذ هذه العملية. حاول مرة أخرى.',
    'unsaved_model' => 'النموذج [:model] غير محفوظ: احفظه قبل تغيير تصنيفاته.',
    'type_too_long' => 'نوع التعدد (morph type) لـ [:model] أطول من :max حرفًا. سجّل اسمًا مستعارًا أقصر باستخدام Relation::morphMap().',
    'key_mismatch' => 'مفتاح [:model] لا يناسب نوع مفاتيح جدول التصنيفات [:type] (pharaonic.categories.key_type).',
    'key_too_long' => 'مفتاح [:model] أطول من :max حرفًا.',
    'invalid_model_class' => 'الصنف [:class] ليس نموذج Eloquent.',
    'table_exists' => 'الجدول [:table] موجود بالفعل، لذلك لا تستطيع pharaonic/laravel-categories إنشاءه. اضبط pharaonic.categories.tables على أسماء أخرى، أو أعد تسمية الجدول الموجود.',

    'command_dry_run' => 'تشغيل تجريبي: لن يتغير شيء. أعد التشغيل مع --apply للتطبيق.',
    'repair_cycle' => 'التصنيفات [:categories] لها سلسلة آباء دائرية: صحّح parent_id لها يدويًا، ثم أعد تشغيل الأمر.',
    'repair_closure_found' => 'هناك :missing صفًا ناقصًا و:extra صفًا خاطئًا في جدول الإغلاق، وسيتم إصلاحها.',
    'repair_closure_fixed' => 'أُضيف :missing صفًا ناقصًا وحُذف :extra صفًا خاطئًا من جدول الإغلاق.',
    'repair_unknown_type' => 'تم تخطي روابط [:type]: ليس صنف نموذج ولا اسمًا مستعارًا للتعدد.',
    'repair_other_connection' => 'تم تخطي روابط [:type]: جدوله على اتصال آخر.',
    'repair_orphans_found' => 'سيُحذف :count رابطًا لنماذج [:type] غير موجودة.',
    'repair_orphans_deleted' => 'حُذف :count رابطًا لنماذج [:type] غير موجودة.',

    'unexpected_type' => 'كان المتوقع :expected، لكن وصل :actual.',
];
