<?php
namespace App\Modules\Defectation;
final class PhotoNumbers {
    /** Номера зависят только от текущего порядка, не от имени файла. */
    public static function map(array $orderedIds): array {
        $map=[]; foreach(array_values($orderedIds) as $i=>$id) $map[(int)$id]=$i+1;
        return $map;
    }
}
