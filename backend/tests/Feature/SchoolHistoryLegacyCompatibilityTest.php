<?php
namespace Tests\Feature;

/** Exercise the existing correction workflows with the new nullable history columns present. */
class SchoolHistoryLegacyCompatibilityTest extends Buoc04CorrectionTest
{
    protected function setUp(): void
    {
        parent::setUp();
        $migration = require database_path('migrations/2026_11_19_000001_add_school_journey.php');
        $migration->up();
        $this->assertTrue(\App\Support\QuyTrinhTruong::ready());
        $this->assertTrue(\App\Support\DinhChinhDangKyTruong::ready());
    }
}
