<?php

namespace Tests\Unit;

use App\Support\LetterNumberFormat;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class LetterNumberFormatTest extends TestCase
{
    public function test_formats_supported_tokens_and_zero_pads_sequence(): void
    {
        $date = CarbonImmutable::create(2026, 12, 13, 10, 0, 0);

        $this->assertSame(
            '007/Ds.Jarak/12/XII/2026',
            LetterNumberFormat::format(
                '{number}/Ds.Jarak/{month}/{month_roman}/{year}',
                7,
                $date
            )
        );
    }

    public function test_format_requires_number_and_rejects_unknown_tokens(): void
    {
        $this->assertNotNull(LetterNumberFormat::error('Ds.Jarak/{year}'));
        $this->assertNotNull(LetterNumberFormat::error('{number}/{unknown}'));
        $this->assertNull(LetterNumberFormat::error('{number}/{month}/{year}'));
    }
}
