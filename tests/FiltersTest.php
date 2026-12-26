<?php

namespace Shree\AdminTables\Tests;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Shree\AdminTables\FiltersTables;
use Shree\AdminTables\Tests\Fixtures\Invoice;
use Shree\AdminTables\Tests\Fixtures\Member;
use Shree\AdminTables\Tests\Fixtures\Payment;

class FiltersTest extends TestCase
{
    use FiltersTables;

    public static function texts(): array
    {
        return [
            'nothing' => [[], ['Coffee', 'Tea_1', null]],
            'empty' => [['note' => ' '], ['Coffee', 'Tea_1', null]],
            'part of it' => [['note' => 'off'], ['Coffee']],
            'an underscore finds itself' => [['note' => 'a_1'], ['Tea_1']],
            'only a percent sign' => [['note' => '%'], ['Coffee', 'Tea_1', null]],
            'a percent sign with text' => [['note' => '%tea'], ['Tea_1']],
            'zero is text' => [['note' => '0'], []],
            'nobody' => [['note' => 'xyz'], []],
            'a list' => [['note' => ['off']], ['Coffee', 'Tea_1', null]],
            'in a relation' => [['member' => 'in'], ['Tea_1', null]],
            'the name of the table in front' => [['full' => 'tea'], ['Tea_1']],
            'both' => [['member' => 'in', 'note' => 'tea'], ['Tea_1']],
        ];
    }

    #[DataProvider('texts')]
    public function test_a_text_box_finds_rows_that_contain_it(array $input, array $expected): void
    {
        $asha = $this->member('Asha');
        $bina = $this->member('Bina');
        $this->payment(['note' => 'Coffee', 'member_id' => $asha->id]);
        $this->payment(['note' => 'Tea_1', 'member_id' => $bina->id]);
        $this->payment(['note' => null, 'member_id' => $bina->id]);

        $query = $this->filterText(Payment::query(), new Request($input), ['note', 'full' => 'payments.note', 'member' => 'member.name']);

        $this->assertSame($expected, $query->orderBy('id')->pluck('note')->all());
    }

    public static function choices(): array
    {
        return [
            'nothing' => [[], [1, 2, 3]],
            'all' => [['paid' => ''], [1, 2, 3]],
            'yes' => [['paid' => '1'], [2, 3]],
            'no' => [['paid' => '0'], [1]],
            'neither' => [['paid' => 'abc'], [1, 2, 3]],
            'has a value' => [['noted' => '1'], [1, 2]],
            'an empty text is a value' => [['noted' => '1', 'paid' => '1'], [2]],
            'has none' => [['noted' => '0'], [3]],
        ];
    }

    #[DataProvider('choices')]
    public function test_yes_and_no(array $input, array $expected): void
    {
        $this->payment(['id' => 1, 'status' => 0, 'note' => 'a']);
        $this->payment(['id' => 2, 'status' => 1, 'note' => '']);
        $this->payment(['id' => 3, 'status' => 1, 'note' => null]);

        $query = $this->filterYesNo(Payment::query(), new Request($input), ['paid' => 'status']);
        $this->filterFilled($query, new Request($input), ['noted' => 'note']);

        $this->assertSame($expected, $query->orderBy('id')->pluck('id')->all());
    }

    public static function dates(): array
    {
        return [
            'none' => [[], ['Asha', 'Bina', 'Chen']],
            'its own name, both days included' => [['joined_from' => '2026-01-01', 'joined_to' => '2026-01-02'], ['Asha', 'Bina']],
            'the other name is not read' => [['date_from' => '2026-01-02'], ['Asha', 'Bina', 'Chen']],
            'a relation' => [['paid_from' => '2026-05-01', 'paid_to' => '2026-05-01'], ['Asha']],
            'one row must fit both ends' => [['paid_from' => '2026-05-10', 'paid_to' => '2026-05-20'], ['Bina']],
            'two ranges together' => [['joined_to' => '2026-01-01', 'paid_from' => '2026-05-10'], ['Asha']],
            'no such day' => [['joined_from' => '2026-02-31'], ['Asha', 'Bina', 'Chen']],
            'not a date' => [['joined_from' => ['2026-01-02'], 'paid_to' => 'yesterday'], ['Asha', 'Bina', 'Chen']],
            'no end' => [['joined_from' => '2026-01-02', 'joined_to' => '9999-12-31'], ['Bina', 'Chen']],
        ];
    }

    #[DataProvider('dates')]
    public function test_several_date_ranges_on_one_list(array $input, array $expected): void
    {
        foreach (['Asha' => '2026-01-01 23:59:59', 'Bina' => '2026-01-02 00:00:00', 'Chen' => '2026-01-03 00:00:00'] as $name => $joined) {
            $this->member($name)->forceFill(['created_at' => $joined])->save();
        }
        $id = fn (string $name) => Member::where('name', $name)->value('id');
        $this->payment(['member_id' => $id('Asha'), 'created_at' => '2026-05-01 23:00:00']);
        $this->payment(['member_id' => $id('Asha'), 'created_at' => '2026-05-30']);
        $this->payment(['member_id' => $id('Bina'), 'created_at' => '2026-05-15']);

        $query = $this->filterDates(Member::query(), new Request($input), name: 'joined');
        $this->filterDates($query, new Request($input), 'payments.created_at', 'paid');

        $this->assertSame($expected, $query->orderBy('name')->pluck('name')->all());
    }

    public static function numbers(): array
    {
        return [
            'nothing' => [[], [1, 2, 3, 4]],
            'from' => [['amount_from' => '10'], [3, 4]],
            'to, included' => [['amount_to' => '10'], [1, 2, 3]],
            'both' => [['amount_from' => '9.5', 'amount_to' => '10.00'], [2, 3]],
            'as numbers, not as text' => [['amount_from' => '9', 'amount_to' => '100'], [2, 3, 4]],
            'zero is a number' => [['amount_to' => '0'], [1]],
            'below zero' => [['amount_from' => '-5', 'amount_to' => '-1'], [1]],
            'the wrong way round' => [['amount_from' => '10', 'amount_to' => '9'], []],
            'not numbers' => [['amount_from' => 'abc', 'amount_to' => ['5']], [1, 2, 3, 4]],
            'another name' => [['paid_from' => '10'], [3, 4]],
        ];
    }

    #[DataProvider('numbers')]
    public function test_numbers_from_and_to(array $input, array $expected): void
    {
        foreach ([1 => -5, 2 => 9.5, 3 => 10, 4 => 100] as $id => $amount) {
            $this->payment(['id' => $id, 'amount' => $amount]);
        }

        $query = $this->filterRange(Payment::query(), new Request($input), ['amount', 'paid' => 'payments.amount']);

        $this->assertSame($expected, $query->orderBy('id')->pluck('id')->all());
    }

    public static function emptyValues(): array
    {
        return [
            'around zero' => [['paid_from' => '0', 'paid_to' => '10'], ['Asha', 'Chen']],
            'only up to' => [['paid_to' => '10'], ['Asha', 'Chen']],
            'only from' => [['paid_from' => '-1'], ['Asha', 'Bina', 'Chen']],
            'zero itself' => [['paid_from' => '0', 'paid_to' => '0'], ['Chen']],
            'above zero' => [['paid_from' => '1'], ['Asha', 'Bina']],
            'below zero' => [['paid_to' => '-1'], []],
            'nothing asked' => [[], ['Asha', 'Bina', 'Chen']],
        ];
    }

    #[DataProvider('emptyValues')]
    public function test_a_missing_value_counts_as_the_number_the_list_shows(array $input, array $expected): void
    {
        $this->payment(['member_id' => $this->member('Asha')->id, 'amount' => 10]);
        $this->payment(['member_id' => $this->member('Bina')->id, 'amount' => 500]);
        $this->member('Chen');
        $names = fn (Builder $query) => $query->orderBy('members.name')->pluck('members.name')->all();

        $query = Member::query()->where('name', '!=', 'nobody');
        $this->assertSame($expected, $names($this->filterRange($query, new Request($input), ['paid' => 'payments.amount'], emptyIs: 0)));

        // The page's own join: then it is a column of that join, and NULL where there is no row.
        $joined = Member::query()->leftJoin('payments', 'payments.member_id', '=', 'members.id');
        $this->assertSame($expected, $names($this->filterRange($joined, new Request($input), ['paid' => 'payments.amount'], 0)));

        // Without the number a missing value is never found.
        $this->assertSame(array_values(array_diff($expected, $input === [] ? [] : ['Chen'])), $names($this->filterRange(Member::query(), new Request($input), ['paid' => 'payments.amount'])));
    }

    public function test_a_filter_on_a_missing_value_stays_inside_the_other_filters(): void
    {
        $this->member('Asha');
        $this->member('Bina');

        $query = $this->filterRange(Member::query()->where('name', 'Asha'), new Request(['paid_to' => '5']), ['paid' => 'payments.amount'], 0);

        $this->assertSame(['Asha'], $query->pluck('name')->all());
    }

    public function test_a_column_of_a_table_the_page_joins_stays_a_column(): void
    {
        $this->payment(['id' => 1, 'member_id' => $this->member('Asha')->id, 'amount' => 5]);
        $this->payment(['id' => 2, 'member_id' => $this->member('Bina')->id, 'amount' => 50]);
        $second = Member::where('name', 'Bina')->value('id');
        $input = new Request(['amount_from' => $second]);
        $on = ['payments.member_id', '=', 'members.id'];

        foreach ([
            'joined after the filter' => $this->filterAmount(Payment::query(), $input, 'members.id')->join('members', ...$on),
            'an alias' => $this->filterAmount(Payment::query()->join('members as u', 'payments.member_id', '=', 'u.id'), $input, 'u.id'),
            'a subquery named as a relation' => $this->filterAmount(Payment::query()->joinSub(Member::query()->selectRaw('id, id + 10 as score'), 'member', 'payments.member_id', '=', 'member.id'), new Request(['amount_from' => $second + 10]), 'member.score'),
            'an alias without as' => $this->filterAmount(Payment::query()->join(DB::raw('members member'), 'payments.member_id', '=', 'member.id'), $input, 'member.id'),
            'an alias named as a relation' => $this->filterAmount(Payment::query()->join('members as member', 'payments.member_id', '=', 'member.id'), $input, 'member.id'),
            'a relation' => $this->filterAmount(Payment::query(), $input, 'member.id'),
        ] as $how => $query) {
            $this->assertSame([2], $query->pluck('payments.id')->all(), $how);
        }

        $aliased = $this->filterAmount(Payment::query()->from('payments as p'), new Request(['amount_from' => '6']), 'p.amount');
        $this->assertSame([2], $aliased->pluck('p.id')->all());

        // With a table prefix, only what is asked can be checked: the tables of the tests have none.
        DB::connection()->setTablePrefix('pre_');
        $prefixed = $this->filterAmount(Payment::query()->joinSub(Member::query(), 'member', 'payments.member_id', '=', 'member.id'), $input, 'member.id')->toRawSql();
        DB::connection()->setTablePrefix('');
        $this->assertStringNotContainsString('exists', $prefixed);
        $this->assertStringContainsString('pre_member', $prefixed);
    }

    public function test_the_date_parts_in_the_page(): void
    {
        $html = Blade::render('<x-admin-tables::filters table="#tblB"><x-admin-tables::dates /><x-admin-tables::dates name="paid_at" compact /></x-admin-tables::filters>');

        // The first is as it always was.
        foreach (['for="filter_period_tblB">Period<', 'id="date_from_tblB" data-table-filter="date_from"', 'id="date_to_tblB" data-table-filter="date_to"'] as $part) {
            $this->assertStringContainsString($part, $html);
        }
        foreach (['for="filter_paid_at_period_tblB">Paid At<', 'id="filter_paid_at_from_tblB" data-table-filter="paid_at_from"', 'aria-label="Paid At: To"'] as $part) {
            $this->assertStringContainsString($part, $html);
        }
        $this->assertSame(1, preg_match_all('/value="custom"\s+hidden/', $html));
        $this->assertSame(2, substr_count($html, 'd-none'));
        $this->assertSame(1, substr_count($html, 'data-compact'));
        $this->assertStringContainsString('data-filter-label="A &lt;b&gt;"', Blade::render('<x-admin-tables::dates name="x" label="A <b>" />'));
    }

    public function test_the_boxes_for_a_range_of_numbers(): void
    {
        $html = Blade::render('<x-admin-tables::range name="credit" />');

        $this->assertStringContainsString('data-filter-range="credit" data-filter-label="Credit"', $html);
        $this->assertStringContainsString('id="filter_credit_from" data-table-filter="credit_from" placeholder="From" aria-label="Credit: From"', $html);
        $this->assertStringContainsString('id="filter_credit_to" data-table-filter="credit_to"', $html);
    }

    public function test_more_filters_fold_away(): void
    {
        $html = Blade::render('<x-admin-tables::filters table="#tblB">a<x-slot:more><x-admin-tables::yes-no name="active" /></x-slot:more></x-admin-tables::filters>');

        $this->assertStringContainsString('data-bs-target="#filters_more_tblB"', $html);
        $this->assertMatchesRegularExpression('/<div class="collapse w-100" id="filters_more_tblB" data-filters-fold>\s*<div class="d-flex[^>]*>.*id="filter_active_tblB"/s', $html);
        $this->assertStringContainsString('data-filters-labels', $html);

        // Nothing to fold: no button, no labels, and an app's own attribute of that name stays one.
        foreach (['<x-slot:more>@if (false) x @endif <!-- none --></x-slot:more>', ''] as $slot) {
            $plain = Blade::render("<x-admin-tables::filters more=\"1\">a$slot</x-admin-tables::filters>");
            $this->assertStringNotContainsString('data-filters-more', $plain);
            $this->assertStringNotContainsString('data-filters-labels', $plain);
        }
    }

    public function test_the_boxes_in_the_page(): void
    {
        $html = Blade::render('<x-admin-tables::filters table="#tblB"><x-admin-tables::text name="full_name" /><x-admin-tables::yes-no name="active" :selected="false" /></x-admin-tables::filters>');

        $this->assertStringContainsString('for="filter_full_name_tblB">Full Name</label>', $html);
        $this->assertStringContainsString('data-table-filter="full_name"', $html);
        $this->assertStringContainsString('id="filter_active_tblB"', $html);
        $this->assertMatchesRegularExpression('/<option value="">All.*<option value="1"\s*>Yes.*<option value="0"\s+selected>No</s', $html);
    }

    public function test_a_menu_with_tick_boxes(): void
    {
        $html = Blade::render('<x-admin-tables::select name="status" :model="$model" multiple :selected="[0]" />', ['model' => Invoice::class]);

        $this->assertMatchesRegularExpression('/<select multiple hidden data-table-filter="status".*<option value="0"\s+selected>Open.*<option value="1"\s*>Paid &amp; &lt;b&gt;/s', $html);
        $this->assertSame(2, substr_count($html, 'data-choice '));
        $this->assertStringNotContainsString('data-choices-search', $html);
        $this->assertStringContainsString('data-choices-search', Blade::render('<x-admin-tables::select name="n" :options="range(0, 10)" multiple />'));
    }

    public function test_a_total_in_the_page(): void
    {
        $this->assertMatchesRegularExpression('/<small>.*<span\s+data-table-total="amount" data-table="#tblList"><\/span>/s', Blade::render('<small><x-admin-tables::total name="amount" /></small>'));
        $this->assertMatchesRegularExpression('/A &lt;b&gt;<\/span>\s*<strong data-table-total="amount" data-table="#tblB">/', Blade::render('<x-admin-tables::total name="amount" label="A <b>" table="#tblB" />'));
    }
}
