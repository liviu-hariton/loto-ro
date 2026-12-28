<?php

namespace LHDev\LotoRo\Tests;

use LHDev\LotoRo\Support\ResultsParser;
use RuntimeException;

class ResultsParserTest extends TestCase
{
    public function test_it_parses_a_page_in_chronological_order(): void
    {
        $draws = (new ResultsParser())->parse(self::fixture('649-1998-01'));

        $this->assertSame(['1998-01-04', '1998-01-11', '1998-01-18', '1998-01-25'], array_column($draws, 'date'));
        $this->assertSame([17, 23, 5, 35, 34, 24], $draws[0]['numbers']);
        $this->assertSame(
            ['category' => 'II (5/6)', 'winners' => '805', 'prize' => 2535100.0, 'report' => 0.0],
            $draws[2]['results'][1]
        );
        $this->assertSame(5727855338.0, $draws[2]['total']);
    }

    public function test_it_keeps_the_decimals(): void
    {
        $draws = (new ResultsParser())->parse(self::fixture('540-2024-03'));
        $last = end($draws);

        $this->assertSame('2024-03-31', $last['date']);
        $this->assertSame(103363.2, $last['results'][0]['prize']);
        $this->assertSame(1204716.0, $last['results'][0]['report']);
        $this->assertSame(1401794.4, $last['total']);
    }

    public function test_it_marks_the_special_draws(): void
    {
        $draws = (new ResultsParser())->parse(self::fixture('649-2024-03'));
        $special = array_values(array_filter($draws, fn($draw) => $draw['special']));

        $this->assertCount(10, $draws);
        $this->assertCount(1, $special);
        $this->assertSame('2024-03-10', $special[0]['date']);
        $this->assertSame([10, 4, 3, 12, 1, 39], $special[0]['numbers']);
    }

    public function test_it_rejects_a_draw_without_a_valid_date(): void
    {
        $this->expectException(RuntimeException::class);

        (new ResultsParser())->parse(str_replace('04.01.1998', 'soon', self::fixture('649-1998-01')));
    }

    public function test_it_reads_the_romanian_number_format(): void
    {
        $this->assertSame(1204716.5, ResultsParser::parseAmount('1.204.716,50'));
        $this->assertSame(0.0, ResultsParser::parseAmount('-'));
        $this->assertNull(ResultsParser::parseAmount(''));
        $this->assertSame(82457, ResultsParser::parseWinners('82.457'));
        $this->assertSame(0, ResultsParser::parseWinners('REPORT'));
    }
}
