<?php
return [
    'application_model' => \App\Models\application::class,
    // Сверить с реальными колонками. Не определяется автоматически по похожим именам.
    'application_branch_column' => 'id_branch',
    'user_branch_column' => 'id_branch',
    'user_active_column' => null,
    'user_role_column' => 'role',
    'staff_roles' => ['admin', 'manager', 'employee', 'руководитель', 'сотрудник'],
    'restricted_roles' => ['service', 'parts', 'сервис', 'запчастист'],
    // Для проекта с собственными ACL/связями ролей замените адаптер.
    'access_adapter' => \App\Services\CaseChat\ProjectAccess::class,
    'document_adapter' => \App\Services\CaseChat\DocumentInbox::class,
    'disk' => 'local', // Только PRIVATE disk, не public.
    'max_files' => 8,
    'max_file_kb' => 15360,
    'mimes' => 'jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,odt,ods,txt,csv',
    // Вложение нельзя отправить, пока адаптер документов не настроен.
    'documents' => [
        'enabled' => false,
        'model' => \App\Models\Document::class,
        'fields' => [
            'application' => 'application_id', 'title' => 'title',
            'path' => 'path', 'disk' => 'disk', 'author' => 'uploaded_by',
            'category' => 'category_id',
        ],
        'unallocated_value' => null,
        // Дополнительные обязательные атрибуты конкретного модуля документов.
        'defaults' => [],
    ],
];
