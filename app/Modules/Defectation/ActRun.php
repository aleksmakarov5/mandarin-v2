<?php
namespace App\Modules\Defectation;
use Illuminate\Database\Eloquent\Model;
class ActRun extends Model {
    protected $table='defectation_act_runs'; protected $guarded=['id'];
    protected $casts=['snapshot'=>'array','document_date'=>'date'];
}
