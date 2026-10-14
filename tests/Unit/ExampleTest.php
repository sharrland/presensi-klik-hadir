<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

// Pengujian unit contoh. Namespace sebelumnya salah (Tests\Feature) sehingga bentrok dengan tests/Feature/ExampleTest.php dan PHPUnit
// berhenti dengan "Cannot declare class ExampleTest".
class ExampleTest extends TestCase
{
    public function test_that_true_is_true(): void
    {
        $this->assertTrue(true);
    }
}