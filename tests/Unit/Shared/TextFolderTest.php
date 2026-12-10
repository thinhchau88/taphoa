<?php

namespace Tests\Unit\Shared;

use App\Shared\Support\TextFolder;
use PHPUnit\Framework\TestCase;

class TextFolderTest extends TestCase
{
    public function test_it_removes_vietnamese_accents_and_lowercases(): void
    {
        $this->assertSame('sua dac ong tho', TextFolder::fold('Sữa đặc Ông Thọ'));
        $this->assertSame('duong tinh luyen bien hoa', TextFolder::fold('ĐƯỜNG tinh luyện Biên Hòa'));
        $this->assertSame('nuoc mam phu quoc 40 do dam', TextFolder::fold('Nước mắm Phú Quốc 40 độ đạm'));
    }

    public function test_it_collapses_whitespace_and_handles_empty_input(): void
    {
        $this->assertSame('bia tiger', TextFolder::fold("  Bia \t  Tiger \n"));
        $this->assertSame('', TextFolder::fold(null));
        $this->assertSame('', TextFolder::fold('   '));
    }
}
