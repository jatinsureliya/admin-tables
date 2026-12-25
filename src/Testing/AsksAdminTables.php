<?php

namespace Shree\AdminTables\Testing;

use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

/**
 * For the app's feature tests: asks its tables for rows the way their pages do, with the columns read out of the views.
 * Sign in as an admin first.
 */
trait AsksAdminTables
{
    /** @param  array<string, mixed>  $parameters  filters, and the route's own parameters */
    protected function askTable(string $route, array $parameters = [], string $search = '', ?string $sortBy = null, string $direction = 'asc'): TestResponse
    {
        $columns = $this->adminTables()[$route] ?? null;
        $this->assertNotNull($columns, "No view has a table for $route.");
        $order = [];

        if ($sortBy !== null) {
            // A checkbox column can hold the same data as the column that sorts.
            $named = array_filter($columns, fn (array $column) => $column['data'] === $sortBy);
            $this->assertNotEmpty($named, "$route has no column $sortBy.");
            $index = array_key_first(array_filter($named, fn (array $column) => $column['orderable'] === 'true'));
            $this->assertNotNull($index, "$route cannot be sorted by $sortBy.");
            $order = ['order' => [['column' => $index, 'dir' => $direction]]];
        }

        return $this->getJson(route($route, $parameters + $order + [
            'draw' => 1,
            'start' => 0,
            'length' => 25,
            'search' => ['value' => $search, 'regex' => 'false'],
            'columns' => $columns,
        ]));
    }

    /**
     * Loads, searches and sorts every table found in the views, and fails with the list of requests that broke.
     *
     * @return array<int, string> routes that were not asked, because they need parameters (a member's id, for example)
     */
    protected function assertAdminTablesAnswer(): array
    {
        $skipped = $broken = [];
        $tables = $this->adminTables();
        $this->assertNotEmpty($tables, 'No tables were found in the views.');

        foreach ($tables as $route => $columns) {
            $requests = [['', null, 'asc'], ['a', null, 'asc']];
            foreach ($columns as $column) {
                if ($column['orderable'] === 'true') {
                    array_push($requests, ['', $column['data'], 'asc'], ['a', $column['data'], 'desc']);
                }
            }

            foreach ($requests as [$search, $sortBy, $direction]) {
                try {
                    $response = $this->askTable($route, ['date_from' => '2020-01-01', 'date_to' => '2030-01-01'], $search, $sortBy, $direction);
                } catch (UrlGenerationException) {
                    $skipped[] = $route;

                    continue 2;
                }

                if ($response->status() !== 200 || $response->json('error') !== null || ! is_array($response->json('data'))) {
                    $broken[] = trim("$route search='$search' sort=$sortBy $direction: {$response->status()} ".strtok((string) $response->json('error', $response->json('message')), "\n"));
                }
            }
        }

        $this->assertSame([], $broken, "Tables that broke:\n".implode("\n", $broken));

        return $skipped;
    }

    /**
     * Every `.DataTable({ ... })` in the admin views whose address is a named route.
     *
     * @return array<string, array<int, array<string, mixed>>> route name => columns
     */
    protected function adminTables(): array
    {
        $tables = [];

        foreach (File::allFiles($this->adminViewsPath()) as $file) {
            foreach (array_slice(preg_split('/\.DataTable\(\s*\{/', $file->getContents()), 1) as $block) {
                if (preg_match('/\bajax\b.*?\broute\(\s*[\'"]([^\'"]+)[\'"]/s', $block, $route)
                    && preg_match('/\bcolumns\s*:\s*\[(.*?)\n\s*\]/s', $block, $list)
                    && Route::has($route[1])) {
                    $tables[$route[1]] = $this->tableColumns($list[1]);
                }
            }
        }

        return $tables;
    }

    /** The folder with the pages that hold the tables. */
    protected function adminViewsPath(): string
    {
        return resource_path('views/admin');
    }

    /**
     * DataTables sorts and searches a column unless the page says `false`. Return false here when your app's DataTables
     * defaults turn both off, so that only columns with `orderable: true` or `searchable: true` count.
     */
    protected function columnsAreOnByDefault(): bool
    {
        return true;
    }

    /** @return array<int, array<string, mixed>> */
    private function tableColumns(string $list): array
    {
        // One {...} per column; a render function may hold a pair of braces of its own.
        preg_match_all('/\{(?:[^{}]|\{(?:[^{}]|\{[^{}]*\})*\})*\bdata\s*:(?:[^{}]|\{(?:[^{}]|\{[^{}]*\})*\})*\}/s', $list, $objects);

        $isOn = fn (string $option, string $object): string => preg_match("/\b$option\s*:\s*(true|false)/", $object, $said)
            ? $said[1]
            : ($this->columnsAreOnByDefault() ? 'true' : 'false');

        return array_map(function (string $object) use ($isOn): array {
            preg_match('/\bdata\s*:\s*[\'"]([^\'"]*)[\'"]/', $object, $data);
            preg_match('/\bname\s*:\s*[\'"]([^\'"]*)[\'"]/', $object, $name);

            return [
                'data' => $data[1] ?? '',
                'name' => $name[1] ?? '',
                'searchable' => $isOn('searchable', $object),
                'orderable' => $isOn('orderable', $object),
                'search' => ['value' => '', 'regex' => 'false'],
            ];
        }, $objects[0]);
    }
}
