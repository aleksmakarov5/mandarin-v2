<?php
namespace App\Modules\Defectation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Sheet extends Model {
    use SoftDeletes;
    protected $table='defectation_sheets';
    protected $guarded=['id'];
    protected $casts=['inspection_date'=>'date','content_revision'=>'integer'];
    public function rows() { return $this->hasMany(Row::class,'defectation_sheet_id')->orderBy('sort_order')->orderBy('id'); }
}
