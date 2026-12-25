<?php

namespace Shree\AdminTables;

/**
 * Search terms for LIKE. A "%" typed by an admin would match every row, so "%" and backslashes are dropped rather than
 * escaped: MySQL and SQLite do not share a default escape character. "_" stays, and still matches itself.
 */
final class Like
{
    public static function contains(string $term, int $max = 100): string
    {
        return '%'.mb_substr(str_replace(['%', '\\'], '', trim($term)), 0, $max).'%';
    }
}
