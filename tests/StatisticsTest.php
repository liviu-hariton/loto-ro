<?php

namespace LHDev\LotoRo\Tests;

use LHDev\LotoRo\Models\LotoRoDraw;

class StatisticsTest extends TestCase
{
    private function draw(string $date, string $numbers, array $results = [], ?float $total = null, string $type = '6/49'): LotoRoDraw
    {
        $draw = LotoRoDraw::create(['draw_type' => $type, 'draw_date' => $date, 'numbers' => $numbers]);

        foreach($results as [$category, $winners, $prize]) {
            $draw->results()->create(['category' => $category, 'winners' => $winners, 'prize' => $prize, 'report' => 0]);
        }

        if($total !== null) {
            $draw->total()->create(['total_prize' => $total]);
        }

        return $draw;
    }

    public function test_only_the_amounts_before_the_denomination_are_divided(): void
    {
        $this->draw('2005-06-30', '1,2,3,4,5,6', [['I (6/6)', '1', 1000000]], 5000000);
        $this->draw('2005-07-01', '1,2,3,4,5,7', [['I (6/6)', '1', 250.5]], 1000.25);

        $this->getJson('/lotoro-prizes-distribution')->assertExactJson([['category' => 'I (6/6)', 'amount' => 350.5]]);
        $this->getJson('/lotoro-total-prize-fund')->assertExactJson(['1500.25']);
        $this->getJson('/lotoro-draw?draw_date=2005-06-30')
            ->assertJsonPath('total.total_prize', 500)
            ->assertJsonPath('results.0.prize', 100);
        $this->getJson('/lotoro-draw?draw_date=2005-07-01')
            ->assertJsonPath('total.total_prize', 1000.25)
            ->assertJsonPath('results.0.prize', 250.5);
    }

    public function test_the_prizes_distribution_contains_only_the_paid_amounts(): void
    {
        $this->draw('2024-01-01', '1,2,3,4,5,6', [['I (6/6)', 'REPORT', 900000], ['IV (3/6)', '8.000', 30]]);
        $this->draw('2024-01-04', '1,2,3,4,5,7', [['I (6/6)', '2', 500.5], ['IV (3/6)', '2.000', 50]]);

        $this->getJson('/lotoro-prizes-distribution')->assertExactJson([
            ['category' => 'IV (3/6)', 'amount' => 340000],
            ['category' => 'I (6/6)', 'amount' => 1001],
        ]);
    }

    public function test_the_winners_are_counted_with_their_thousands(): void
    {
        $this->draw('2024-01-01', '1,2,3,4,5,6', [['I (6/6)', 'REPORT', 900000], ['IV (3/6)', '8.000', 30]]);
        $this->draw('2024-01-04', '1,2,3,4,5,7', [['I (6/6)', '2', 500], ['IV (3/6)', '2.000', 50]]);

        $this->getJson('/lotoro-total-winners')->assertExactJson([
            'total_winners' => 10002,
            'winners_with_prizes' => [
                ['category' => 'I (6/6)', 'total_winners' => 2, 'prize_per_winner' => '500.00'],
                ['category' => 'IV (3/6)', 'total_winners' => 10000, 'prize_per_winner' => '34.00'],
            ],
        ]);
    }

    public function test_an_old_draw_without_a_total_can_be_loaded(): void
    {
        $this->draw('1998-01-04', '1,2,3,4,5,6');

        $this->getJson('/lotoro-draw?draw_date=1998-01-04')
            ->assertOk()
            ->assertJsonPath('numbers', ['1', '2', '3', '4', '5', '6'])
            ->assertJsonPath('total', null);
    }

    public function test_the_draw_type_accepts_both_notations(): void
    {
        $this->draw('2024-01-01', '1,2,3,4,5,6');
        $this->draw('2024-01-01', '11,12,13,14,15,16', type: '5/40');

        foreach(['649' => 1, '6/49' => 1, '540' => 11, '5/40' => 11] as $type => $first) {
            $this->getJson('/lotoro-draw?draw_date=2024-01-01&draw_type='.$type)->assertJsonPath('numbers.0', (string)$first);
        }

        $this->getJson('/lotoro-draw?draw_type=777')->assertStatus(422);
    }

    public function test_the_pool_size_follows_the_draw_type(): void
    {
        $this->draw('2024-01-01', '1,2,3,4,5,6');
        $this->draw('2024-01-01', '1,2,3,4,5,6', type: '5/40');

        $this->getJson('/lotoro-not-drawn-numbers')->assertExactJson(range(7, 49));
        $this->getJson('/lotoro-not-drawn-numbers?draw_type=6/49')->assertExactJson(range(7, 49));
        $this->getJson('/lotoro-not-drawn-numbers?draw_type=5/40')->assertExactJson(range(7, 40));
    }

    public function test_the_special_draw_can_be_requested(): void
    {
        $this->fakeSource();
        $this->fetchMonth('649', 2024, 3);

        $this->getJson('/lotoro-draw?draw_date=2024-03-10')->assertJsonPath('special', false)->assertJsonPath('numbers.0', '39');
        $this->getJson('/lotoro-draw?draw_date=2024-03-10&special=1')->assertJsonPath('special', true)->assertJsonPath('numbers.0', '10');
        $this->getJson('/lotoro-draws')->assertJsonCount(9);
    }

    public function test_the_numbers_are_ranked_by_frequency(): void
    {
        $this->draw('2024-01-01', '1,2,3,4,5,6');
        $this->draw('2024-01-04', '1,2,3,4,5,7');
        $this->draw('2024-01-07', '1,8,9,10,11,12');

        $this->assertSame(['1' => 3], $this->getJson('/lotoro-most-drawn-numbers?limit=1')->json());
        $this->assertNotContains(3, $this->getJson('/lotoro-least-drawn-numbers?limit=7')->json());
    }

    public function test_the_generated_numbers_are_unique_and_in_range(): void
    {
        $numbers = $this->getJson('/lotoro-generate-numbers?draw_type=5/40')->json();

        $this->assertCount(6, array_unique($numbers));
        $this->assertLessThanOrEqual(40, max($numbers));

        // without any history, all the numbers have the same probability
        $probability = $this->getJson('/lotoro-generate-numbers?draw_type=5/40&probability=1')->json('probability');
        $this->assertEqualsWithDelta((1 / 40) ** 6, $probability, 1e-15);
    }
}
