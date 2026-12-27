<?php

/* For tests/page.test.mjs: makes HTML of the Blade text it reads, with the real components. */

use Illuminate\Support\Facades\Blade;
use Shree\AdminTables\Tests\TestCase;

require __DIR__.'/../vendor/autoload.php';

(new class('page') extends TestCase {})->createApplication();

echo Blade::render(stream_get_contents(STDIN));
