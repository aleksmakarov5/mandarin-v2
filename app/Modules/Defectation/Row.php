<?php
namespace App\Modules\Defectation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Row extends Model {
    use SoftDeletes;
    protected $table='defectation_rows'; protected $guarded=['id'];
    protected $casts=['photo_file_id'=>'integer','sort_order'=>'integer'];
}
