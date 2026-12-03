<?php
return [
    'application_model' => \App\Models\Application::class,

    /*
     * В Application филиал дела хранится в our_company.
     */
    'application_branch_column' => 'our_company',

    /*
     * У User нет прямого id_branch.
     * Филиал определяется через User::branchRoles().
     * ProjectAccess не должен обращаться к users.id_branch.
     */
    'user_branch_column' => null,

    /*
     * Активность хранится в таблице назначений филиала.
     */
    'user_active_column' => 'is_active',

    /*
     * Прямого поля users.role нет.
     * Роль определяется через user_group_id
     * в связях branchRoles.
     */
    'user_role_column' => null,

    /*
     * Роли сотрудников, которым доступна вся переписка дела.
     * Используем реальные user_group_id проекта.
     */
    'staff_roles' => [
        2,
        3,
        5,
        6,
        7,
    ],

    /*
     * 8 — СТО, 9 — СПМ.
     * Они не видят весь чат: только свои сообщения
     * и сообщения, в которых являются получателями.
     */
    'restricted_roles' => [
        8,
        9,
    ],

    'access_adapter' =>
        \App\Services\CaseChat\ProjectAccess::class,

    'document_adapter' =>
        \App\Services\CaseChat\DocumentInbox::class,

    'disk' => 'local',

    'max_files' => 8,
    'max_file_kb' => 15360,

    'mimes' => implode(',', [
        'jpg',
        'jpeg',
        'png',
        'gif',
        'webp',
        'pdf',
        'doc',
        'docx',
        'xls',
        'xlsx',
        'odt',
        'ods',
        'txt',
        'csv',
    ]),

    /*
     * Пока не включаем.
     * На следующем шаге подключим вложения
     * к Document + DocumentFile и категории unassigned.
     */
    'documents' => [
        'enabled' => false,
        'model' => \App\Models\Document::class,
        'fields' => [
            'application' => 'application_id',
            'title' => 'title',
            'path' => 'path',
            'disk' => 'disk',
            'author' => 'uploaded_by',
            'category' => 'category_id',
        ],
        'unallocated_value' => null,
        'defaults' => [],
    ],
];
