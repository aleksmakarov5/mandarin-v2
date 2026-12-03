<?php
namespace Tests\Feature;
use Tests\TestCase;
final class DefectationRoutesTest extends TestCase {
 public function test_guest_cannot_list_sheets(): void { $this->getJson('/api/applications/1/defectation/sheets')->assertUnauthorized(); }
 public function test_guest_cannot_create_act(): void { $this->postJson('/api/applications/1/defectation/acts',[])->assertUnauthorized(); }
 public function test_guest_cannot_read_photo(): void { $this->getJson('/api/applications/1/defectation/photos/1')->assertUnauthorized(); }
}
