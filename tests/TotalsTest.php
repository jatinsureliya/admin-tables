<?php

namespace Shree\AdminTables\Tests;

use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Shree\AdminTables\AdminTable;
use Shree\AdminTables\Tests\Fixtures\Member;
use Shree\AdminTables\Tests\Fixtures\Payment;
use Shree\AdminTables\Totals;
use Yajra\DataTables\Facades\DataTables;

class TotalsTest extends TestCase
{
    /** @param  array<string, mixed>  $request */
    private function answer(AdminTable $table, array $request = []): array
    {
        request()->merge($request + ['draw' => 1, 'start' => 0, 'length' => 10, 'columns' => [
            ['data' => 'id', 'name' => 'id', 'searchable' => 'false', 'orderable' => 'true', 'search' => ['value' => '']],
            ['data' => 'note', 'name' => 'note', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '']],
            ['data' => 'member.name', 'name' => 'member.name', 'searchable' => 'false', 'orderable' => 'true', 'search' => ['value' => '']],
        ], 'order' => [['column' => 0, 'dir' => 'asc']]]);

        return $table->toJson()->getData(true);
    }

    public function test_totals_cover_every_page_and_follow_the_search_and_the_sort(): void
    {
        for ($i = 0; $i < 25; $i++) {
            $this->payment(['amount' => 100.25, 'status' => 1, 'note' => $i < 3 ? 'first' : 'rest']);
        }
        $table = fn () => DataTables::eloquent(Payment::query()->with('member'))->totals(['amount', 'status']);

        $this->assertSame(['amount' => '2,506.25', 'status' => '25.00'], $this->answer($table())['totals']);
        $this->assertSame('2,506.25', $this->answer($table(), ['start' => 20])['totals']['amount']);
        $this->assertSame('2,506.25', $this->answer($table(), ['start' => 20, 'order' => [['column' => 2, 'dir' => 'desc']]])['totals']['amount']);
        $this->assertSame('300.75', $this->answer($table(), ['order' => [], 'search' => ['value' => 'first']])['totals']['amount']);
        $this->assertSame('0.00', $this->answer($table(), ['search' => ['value' => 'nobody']])['totals']['amount']);
    }

    public function test_each_column_keeps_its_own_decimals_and_other_values_stay(): void
    {
        $this->payment(['amount' => 1234.5, 'status' => 2]);

        $answer = $this->answer(DataTables::eloquent(Payment::query())->with(['label' => 'x'])->totals('amount', 4)->totals('status', 0)->withQuery('pending', fn ($query) => 7));

        $this->assertSame(['amount' => '1,234.5000', 'status' => '2'], $answer['totals']);
        $this->assertSame(['x', 7], [$answer['label'], $answer['pending']]);
    }

    public function test_a_row_that_a_join_repeats_counts_once(): void
    {
        $member = $this->member();
        foreach (['a', 'b'] as $name) {
            DB::table('friends')->insert(['member_id' => $member->id, 'friend_id' => DB::table('people')->insertGetId(['name' => $name])]);
        }

        $query = Member::query()->join('friends', 'friends.member_id', '=', 'members.id');

        $this->assertSame('9000', (string) Totals::of($query, ['id'])['id']);
        $this->assertSame('9000', (string) Totals::of(Member::query()->distinct(), ['id'])['id']);
    }

    public function test_a_distinct_list_is_added_up_as_it_is_listed(): void
    {
        $member = $this->member();
        foreach ([10, 10, 10, 5] as $amount) {
            $this->payment(['member_id' => $member->id, 'amount' => $amount]);
        }
        $sum = fn ($query) => (float) Totals::of($query, ['amount'])['amount'];

        $this->assertSame(15.0, $sum(Payment::query()->select('member_id', 'amount')->distinct()));
        $this->assertSame(10.0, $sum(Payment::query()->select('member_id', 'amount')->distinct()->where('amount', '>', 5)->orderByDesc('amount')->limit(1)->offset(1)));
        $this->assertSame(35.0, $sum(Payment::query()->select('id', 'amount')->distinct()));
        $this->assertSame(35.0, $sum(Payment::query()->distinct()));
    }

    public function test_a_table_without_totals_sends_none(): void
    {
        $this->assertArrayNotHasKey('totals', $this->answer(DataTables::eloquent(Payment::query())));
    }

    public function test_a_file_does_not_wait_for_totals(): void
    {
        $this->assertArrayNotHasKey('totals', $this->answer(DataTables::eloquent(Payment::query())->totals('amount'), ['export' => 'rows']));
    }

    public function test_a_grouped_query_is_refused(): void
    {
        $this->expectException(LogicException::class);
        Totals::of(Payment::query()->groupBy('member_id'), ['amount']);
    }

    public function test_a_column_of_another_model_is_refused(): void
    {
        $this->expectException(LogicException::class);
        DataTables::eloquent(Payment::query())->totals('member.id');
    }

    public static function sums(): array
    {
        return [
            'no rows' => [null, 2, '0.00'],
            'a number' => [1234.5, 2, '1,234.50'],
            'text' => ['1234.5000', 2, '1,234.50'],
            'more digits than a float holds' => ['12345678901234567.8915', 4, '12,345,678,901,234,567.8915'],
            'rounded up over a nine' => ['999.995', 2, '1,000.00'],
            'rounded down' => ['0.004', 2, '0.00'],
            'below zero' => ['-1234567.125', 2, '-1,234,567.13'],
            'no minus in front of nothing' => ['-0.001', 2, '0.00'],
            'whole' => ['1999.5', 0, '2,000'],
            'small' => ['0.05', 2, '0.05'],
        ];
    }

    #[DataProvider('sums')]
    public function test_sums_are_shown_exactly(mixed $sum, int $decimals, string $expected): void
    {
        $this->assertSame($expected, Totals::format($sum, $decimals));
    }

    public function test_a_very_large_total_keeps_its_cents(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->payment(['amount' => 9999999999.33]);
        }

        $this->assertSame('29,999,999,997.99', $this->answer(DataTables::eloquent(Payment::query())->totals('amount'))['totals']['amount']);
    }
}
