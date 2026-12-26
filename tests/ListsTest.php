<?php

namespace Shree\AdminTables\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Shree\AdminTables\FiltersTables;
use Shree\AdminTables\Lists;
use Shree\AdminTables\Tests\Fixtures\Invoice;
use Shree\AdminTables\Tests\Fixtures\InvoiceStatus;

class ListsTest extends TestCase
{
    use FiltersTables;

    public function test_a_list_is_found_by_its_column(): void
    {
        $this->assertSame([0 => 'Open', 1 => 'Paid & <b>done</b>'], Lists::names(Invoice::class, 'status'));
        $this->assertSame(['cash' => 'Cash', 'bank' => 'Bank'], Lists::names(Invoice::class, 'pay_method'));
    }

    public function test_a_missing_list_says_which_method_to_write(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('getShippingMethodAll()');
        Lists::names(Invoice::class, 'shipping_method');
    }

    /** @return array<string, array{mixed, string}> */
    public static function values(): array
    {
        return [
            'number' => [1, 'success'], 'text' => ['1', 'success'], 'true' => [true, 'success'],
            'zero' => [0, 'warning'], 'text zero' => ['0', 'warning'], 'false' => [false, 'warning'],
            'unknown' => [7, 'danger'], 'words' => ['abc', 'danger'], 'empty' => [null, 'danger'], 'no text' => ['', 'danger'],
        ];
    }

    #[DataProvider('values')]
    public function test_a_model_finds_its_own_row(mixed $value, string $class): void
    {
        $this->assertSame($class, (new Invoice)->forceFill(['status' => $value])->getStatus()['class']);
    }

    public function test_a_model_can_name_another_list(): void
    {
        $this->assertSame('Bank', (new Invoice)->forceFill(['note' => 'bank'])->listed('note', 'pay_method')['name']);
        $this->assertSame('-', (new Invoice)->forceFill(['note' => 'gold'])->listed('note', 'pay_method')['name']);
    }

    /** @return array<string, array{array<string, mixed>, array<int, string>}> */
    public static function filters(): array
    {
        return [
            'none' => [[], ['cash', 'bank', 'gold']],
            'empty' => [['status' => ''], ['cash', 'bank', 'gold']],
            'zero' => [['status' => '0'], ['cash']],
            'one' => [['status' => '1'], ['bank', 'gold']],
            'not in the list' => [['status' => '7'], []],
            'words, which MySQL reads as 0' => [['status' => 'abc'], []],
            'number with words' => [['status' => '1abc'], []],
            'several' => [['status' => ['0', '1']], ['cash', 'bank', 'gold']],
            'one of several' => [['status' => ['1']], ['bank', 'gold']],
            'several, some not in the list' => [['status' => ['0', 'abc', '7']], ['cash']],
            'several, none in the list' => [['status' => ['abc', '7']], []],
            'several, all empty' => [['status' => ['', null]], ['cash', 'bank', 'gold']],
            'a list in a list' => [['status' => [['1']]], ['cash', 'bank', 'gold']],
            'another column' => [['pay_method' => 'bank'], ['bank']],
            'in the column but not in the list' => [['pay_method' => 'gold'], []],
            'a list with another name' => [['how' => 'bank'], ['bank']],
            'a list with another name, not in it' => [['how' => 'gold'], []],
            'both' => [['status' => '1', 'pay_method' => 'cash'], []],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<int, string>  $expected
     */
    #[DataProvider('filters')]
    public function test_only_values_of_the_list_match(array $input, array $expected): void
    {
        $this->payment(['status' => 0, 'note' => 'cash']);
        $this->payment(['status' => 1, 'note' => 'bank']);
        $this->payment(['status' => 1, 'note' => 'gold']);

        $query = $this->filterLists(Invoice::query(), new Request($input), ['status', 'pay_method' => 'note', 'how' => ['note', 'pay_method']]);

        $this->assertSame($expected, $query->orderBy('id')->pluck('note')->all());
    }

    public function test_a_select_reads_the_model(): void
    {
        $html = Blade::render('<x-admin-tables::select name="status" :model="$model" selected="0" /><x-admin-tables::select name="how" list="pay_method" label="How" :model="$model" />', ['model' => Invoice::class]);

        $this->assertStringContainsString('>Status</label>', $html);
        $this->assertMatchesRegularExpression('/<option value="0"\s+selected>Open<\/option>/', $html);
        $this->assertStringContainsString('Paid &amp; &lt;b&gt;done&lt;/b&gt;</option>', $html);
        $this->assertStringContainsString('data-table-filter="how"', $html);
        $this->assertMatchesRegularExpression('/<option value="bank"\s*>Bank<\/option>/', $html);
    }

    public function test_a_select_makes_its_label_from_its_name(): void
    {
        $this->assertStringContainsString('>Pay Method</label>', Blade::render('<x-admin-tables::select name="pay_method" :options="[]" />'));
    }

    public function test_a_select_without_choices_says_what_to_give(): void
    {
        $this->expectException(ViewException::class);
        $this->expectExceptionMessage('a :model or :options');
        Blade::render('<x-admin-tables::select name="status" />');
    }

    public function test_a_filter_without_a_list_fails_before_anyone_uses_it(): void
    {
        $this->expectExceptionMessage('getHowAll()');
        $this->filterLists(Invoice::query(), new Request, ['how' => 'note']);
    }

    public function test_a_column_that_is_an_enum(): void
    {
        $invoice = (new Invoice)->mergeCasts(['status' => InvoiceStatus::class])->forceFill(['status' => InvoiceStatus::Paid]);

        $this->assertSame('success', $invoice->getStatus()['class']);
    }

    public function test_an_app_with_a_language_file_named_like_a_word(): void
    {
        // As __('Status') gives with lang/en/status.php: the whole file.
        app('translator')->addLines(['Status.a' => 'x', 'Search.a' => 'x', 'First.a' => 'x', 'Export.a' => 'x'], 'en');
        $this->assertIsArray(__('Status'));

        $this->assertStringContainsString('>Status</label>', Blade::render('<x-admin-tables::select name="status" :options="[]" />'));
        $texts = Blade::render('<x-admin-tables::texts />');
        $this->assertStringContainsString('Search:', $texts);
        $this->assertStringNotContainsString('{\\u0022a\\u0022', $texts);
    }
}
