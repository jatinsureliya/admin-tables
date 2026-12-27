<?php

namespace Shree\AdminTables\Tests;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Shree\AdminTables\FiltersTables;
use Shree\AdminTables\Tests\Fixtures\Member;

class SearchOptionsTest extends TestCase
{
    use FiltersTables;

    /** @return array{0: array<int, string>, 1: bool} the texts, and whether there are more */
    private function found(array $request, ?Builder $query = null, array $columns = ['name']): array
    {
        $answer = $this->searchOptions(new Request($request), $query ?? Member::query(), $columns, fn (Member $member) => $member->name)->getData(true);

        return [array_column($answer['options'], 'text'), $answer['more']];
    }

    private function members(string ...$names): void
    {
        foreach ($names as $name) {
            $this->member($name);
        }
    }

    public function test_the_first_twenty_by_name(): void
    {
        $this->members('Zoe', 'Asha');
        $this->assertSame([['Asha', 'Zoe'], false], $this->found([]));

        $this->members(...array_map(fn (int $i) => sprintf('Many %02d', $i), range(1, 19)));
        [$names, $more] = $this->found([]);
        $this->assertSame([20, 'Asha', 'Many 19', true], [count($names), $names[0], $names[19], $more]);
        $this->assertSame([['Many 19'], false], $this->found(['search' => ' any 19 ']));
    }

    public function test_an_exact_match_is_on_top_and_there_once(): void
    {
        $this->members(...array_map(fn (int $i) => sprintf('Aan %02d', $i), range(1, 25)));
        $this->members('An');
        [$names, $more] = $this->found(['search' => 'An']);

        $this->assertSame(['An', 'Aan 01', 20, true], [$names[0], $names[1], count($names), $more]);
        $this->assertSame([['An'], false], $this->found(['search' => 'An'], Member::query()->where('name', 'An')));
    }

    public function test_signs_that_mean_something_to_a_database(): void
    {
        $this->members('100% Asha', 'Ravi', '<script>');

        $this->assertSame([['<script>'], false], $this->found(['search' => '<script>']));
        $this->assertSame([['100% Asha'], false], $this->found(['search' => '100%']));
        $this->assertSame([[], false], $this->found(['search' => "x' or 1=1"]));
        $this->assertCount(3, $this->found(['search' => ['a']])[0]);
    }

    public function test_a_number_column_finds_only_that_number(): void
    {
        $this->members('Asha', 'Ravi');
        $id = Member::where('name', 'Ravi')->value('id');

        $this->assertSame([['Ravi'], false], $this->found(['search' => (string) $id], columns: ['id', 'name']));
        $this->assertSame([[], false], $this->found(['search' => $id.'abc'], columns: ['id', 'name']));
    }

    public function test_a_row_without_a_name_can_be_chosen(): void
    {
        $this->members(' ', '0');
        $ids = Member::orderBy('name')->pluck('id');

        $this->assertSame([["#$ids[0]", '0'], false], $this->found([]));
    }

    public function test_the_name_of_one_choice(): void
    {
        $this->members('Asha', 'Ravi');
        $id = Member::where('name', 'Ravi')->value('id');

        $this->assertSame([['Ravi'], false], $this->found(['id' => (string) $id]));
        foreach (["{$id}x", '0', '', [$id]] as $other) {
            $this->assertSame([[], false], $this->found(['id' => $other]));
        }
    }

    public function test_the_query_is_the_limit_and_its_own_order_stays(): void
    {
        $this->members('Asha', 'Ravi', 'Zoe');
        $without = Member::query()->where('name', '!=', 'Ravi')->orderByDesc('name');

        $this->assertSame([['Zoe', 'Asha'], false], $this->found([], $without->clone()));
        $this->assertSame([[], false], $this->found(['search' => 'Ravi'], $without->clone()));
        $this->assertSame([[], false], $this->found(['id' => Member::where('name', 'Ravi')->value('id')], $without->clone()));
    }

    public function test_the_answer_holds_only_the_key_and_the_text(): void
    {
        $this->members('Asha');
        $answer = $this->searchOptions(new Request, Member::query(), ['name'], fn (Member $member) => $member->name)->getData(true);

        $this->assertSame(['options' => [['id' => (string) Member::value('id'), 'text' => 'Asha']], 'more' => false], $answer);
    }
}
