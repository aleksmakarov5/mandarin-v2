<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
final class DefectationConfigureHda extends Command {
 protected $signature='defectation:configure-hda {documentTypeId} {--confirm}';
 protected $description='Перенести существующий тип АСП в Подтверждающие, печатную форму hda — в Исходящие';
 public function handle(): int {
    $type=DB::table('document_types')->where('id',$this->argument('documentTypeId'))->first();
    $form=DB::table('print_form_types')->where('code','hda')->first();
    if(!$type||!$form){$this->error('Не найден существующий тип документа или форма hda');return self::FAILURE;}
    $this->line(json_encode(['document_type'=>$type,'form'=>$form],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
    if(!$this->option('confirm')){$this->warn('Ничего не изменено. Проверьте ID типа АСП, затем повторите с --confirm.');return self::SUCCESS;}
    $this->warn('Сначала сделайте backup. Существующие документы этого типа тоже переместятся в новую категорию.');
    DB::transaction(function()use($type,$form){
        DB::table('document_types')->where('id',$type->id)->update(['category'=>config('defectation.supporting_category')]);
        DB::table('print_form_types')->where('id',$form->id)->update(['category'=>config('defectation.outgoing_form_category')]);
    });
    $this->info('Готово. Укажите DEFECTATION_HDA_TYPE_ID='.$type->id.' в .env и очистите config cache.');return self::SUCCESS;
 }
}
