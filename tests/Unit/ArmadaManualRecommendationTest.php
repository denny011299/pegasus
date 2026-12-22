<?php

namespace Tests\Unit;

use App\Support\DevManualSync\ArmadaManualService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class ArmadaManualRecommendationTest extends TestCase
{
    public function test_plate_inside_ipm_notes_is_recommended(): void
    {
        $rows = $this->recommend(
            [[
                'id' => 'p1',
                'pic_name' => 'Budi',
                'nomer_pol' => 'L 8533 N',
                'nomer_telp' => '',
                'ipm_customers' => [],
            ]],
            [[
                'customer_id' => 5,
                'customer_pic' => 'KHOIRUL',
                'customer_notes' => 'L 8533 N (Khoirul)',
                'customer_pic_phone' => '08',
                'ref_armada_id' => null,
                'status' => 1,
            ]]
        );

        $this->assertSame('plate', $rows[0]['recommend']['kind']);
        $this->assertSame(5, $rows[0]['recommend']['customers'][0]['customer_id']);
        $this->assertSame('Ada rekomendasi: No Pol sama', $rows[0]['recommend']['label']);
    }

    public function test_same_plate_and_pic_is_exact(): void
    {
        $rows = $this->recommend(
            [[
                'id' => 'p1',
                'pic_name' => 'Agus',
                'nomer_pol' => 'W9518PG',
                'nomer_telp' => '',
                'ipm_customers' => [],
            ]],
            [[
                'customer_id' => 4,
                'customer_pic' => 'AGUS',
                'customer_notes' => 'W 9518 PG (Agus)',
                'customer_pic_phone' => '',
                'ref_armada_id' => null,
                'status' => 1,
            ]]
        );

        $this->assertSame('exact', $rows[0]['recommend']['kind']);
        $this->assertSame('Ada rekomendasi: No Pol dan PIC sama', $rows[0]['recommend']['label']);
    }

    public function test_no_match_says_there_is_no_recommendation(): void
    {
        $rows = $this->recommend(
            [[
                'id' => 'p1',
                'pic_name' => 'Carry',
                'nomer_pol' => 'L 0000 N',
                'nomer_telp' => '',
                'ipm_customers' => [],
            ]],
            [[
                'customer_id' => 5,
                'customer_pic' => 'KHOIRUL',
                'customer_notes' => 'L 8533 N (Khoirul)',
                'customer_pic_phone' => '',
                'ref_armada_id' => null,
                'status' => 1,
            ]]
        );

        $this->assertSame('none', $rows[0]['recommend']['kind']);
        $this->assertSame('Tidak ada rekomendasi', $rows[0]['recommend']['label']);
    }

    /**
     * @param  list<array<string, mixed>>  $pmo
     * @param  list<array<string, mixed>>  $ipm
     * @return list<array<string, mixed>>
     */
    private function recommend(array $pmo, array $ipm): array
    {
        $method = new ReflectionMethod(ArmadaManualService::class, 'attachRecommendations');
        $method->setAccessible(true);
        $method->invokeArgs(new ArmadaManualService(), [&$pmo, $ipm]);

        return $pmo;
    }
}
