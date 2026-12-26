<?php

namespace Shree\AdminTables\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Shree\AdminTables\FiltersTables;
use Shree\AdminTables\Tests\Fixtures\Invoice;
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
