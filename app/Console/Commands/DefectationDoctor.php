<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
final class DefectationDoctor extends Command {
 protected $signature='defectation:doctor'; protected $description='Проверка интеграции вкладки Дефектовка без изменения данных';
 public function handle(): int {
    $errors=0;
    foreach(['defectation_sheets'=>['id','application_id','gallery_document_id','title','inspection_date','content_revision','request_key','deleted_at'],
             'defectation_rows'=>['id','defectation_sheet_id','photo_file_id','part_name','damage','repair_action','expert_opinion','sort_order','deleted_at'],
             'defectation_act_runs'=>['request_key','request_hash','snapshot','status','document_id','document_file_id']] as $t=>$columns){
        if(!Schema::hasTable($t)){ $this->error('Нет таблицы '.$t);$errors++;continue; }
        foreach($columns as $c)if(!Schema::hasColumn($t,$c)){ $this->error("Нет {$t}.{$c}");$errors++; }
    }
    try{$type=app(\App\Modules\Defectation\ActService::class)->documentType();$this->info('Тип АСП: '.$type->id.', категория: '.$type->category);}catch(\Throwable $e){$this->error($e->getMessage());$errors++;}
    $forms=DB::table('print_form_types')->where('code','hda')->get();$this->line('Форма hda: '.$forms->toJson(JSON_UNESCAPED_UNICODE));
    $this->line('Gate создания: '.config('defectation.generate_ability').' (по умолчанию запрет до определения Gate).');
    $this->line('Роли запрета: '.json_encode(config('defectation.forbidden_generation_roles'),JSON_UNESCAPED_UNICODE));
    foreach([\App\Services\PrintForms\StandardPrintFormSourceBuilder::class,\App\Services\PrintForms\StandardPrintFormContextBuilder::class,\App\Services\PrintForms\DocxFormPreviewGenerator::class] as $c){
        if(!class_exists($c)){$this->error('Нет класса '.$c);$errors++;}
    }
    if(class_exists(\App\Services\PrintForms\DocxFormPreviewGenerator::class)){
        $m=new \ReflectionMethod(\App\Services\PrintForms\DocxFormPreviewGenerator::class,'generate');$this->line('generate: '.implode(', ',array_map(fn($p)=>$p->getName(),$m->getParameters())));
    }
    $routes=collect(app('router')->getRoutes()->getRoutes())->filter(fn($r)=>str_contains($r->uri(),'/defectation/'))->count();
    if(!$routes){$this->error('Маршруты не подключены');$errors++;}else $this->info('Маршрутов: '.$routes);
    $this->warn('Дополнительно сверить: policy конкретного документа, коды supporting/outgoing, обязательные колонки documents, порядок основной галереи, web/bearer auth, retry_after > timeout.');
    return $errors?self::FAILURE:self::SUCCESS;
 }
}
