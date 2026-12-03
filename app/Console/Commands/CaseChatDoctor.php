<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use App\Services\CaseChat\DocumentInbox;
class CaseChatDoctor extends Command
{
    protected $signature = 'case-chat:doctor';
    protected $description = 'Проверить привязки внутреннего чата к проекту';
    public function handle(): int
    {
        $errors = [];
        foreach ([['application_model','application_branch_column'], ['user_model','user_branch_column']] as [$modelKey,$columnKey]) {
            $class = $modelKey === 'user_model' ? \App\Models\User::class : config('case_chat.'.$modelKey);
            if (!class_exists($class)) { $errors[] = 'Нет модели '.$class; continue; }
            $model = new $class;
            if (!Schema::hasColumn($model->getTable(), config('case_chat.'.$columnKey))) $errors[] = 'Нет колонки филиала: '.$columnKey;
        }
        foreach (['case_chat_messages','case_chat_recipients','case_chat_attachments','case_chat_notifications'] as $table)
            if (!Schema::hasTable($table)) $errors[] = 'Нет таблицы '.$table;
        $access = app(\App\Services\CaseChat\ProjectAccess::class);
        $unknown = 0;
        \App\Models\User::query()->chunkById(200, function ($users) use ($access, &$unknown) {
            foreach ($users as $user) if ($access->role($user) === null) $unknown++;
        });
        if ($unknown) $errors[] = 'Пользователей с неизвестной ролью: '.$unknown.'. Сопоставьте роли в конфиге/адаптере.';
        if (config('case_chat.disk') === 'public') $errors[] = 'Нельзя использовать публичный диск.';
        try { app(DocumentInbox::class)->assertReady(); } catch (\Throwable $e) { $errors[] = 'Не готовы документы: '.$e->getMessage(); }
        foreach ($errors as $error) $this->error($error);
        if ($errors) return 1;
        $this->info('Базовые привязки проверены. Проверьте ACL и сквозные сценарии из TESTING.md.'); return 0;
    }
}
