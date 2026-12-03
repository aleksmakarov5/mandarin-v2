<?php
namespace Tests\Unit;
use PHPUnit\Framework\TestCase;
use App\Modules\Defectation\PhotoNumbers;
final class DefectationPhotoNumbersTest extends TestCase {
 public function test_number_changes_without_changing_photo_identity(): void {
    $this->assertSame(2,PhotoNumbers::map([10,20,30])[20]);
    $this->assertSame(1,PhotoNumbers::map([20,10,30])[20]);
 }
 public function test_removed_photo_has_no_neighbour_substitution(): void {
    $this->assertArrayNotHasKey(20,PhotoNumbers::map([10,30]));
 }
 public function test_empty_gallery(): void { $this->assertSame([],PhotoNumbers::map([])); }
}
