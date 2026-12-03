<?php
namespace App\Providers;
use Illuminate\Support\ServiceProvider;
use App\Services\CaseChat\ProjectAccess;
use App\Services\CaseChat\DocumentInbox;
class CaseChatServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(config_path('case_chat.php'), 'case_chat');
        $this->app->bind(ProjectAccess::class, fn ($app) => new (config('case_chat.access_adapter'))());
        $this->app->bind(DocumentInbox::class, fn ($app) => new (config('case_chat.document_adapter'))());
    }
    public function boot(): void
    {
        if ($this->app->runningInConsole()) $this->commands([\App\Console\Commands\CaseChatDoctor::class]);
    }
}
