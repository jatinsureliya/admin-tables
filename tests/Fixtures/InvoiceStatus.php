<?php

namespace Shree\AdminTables\Tests\Fixtures;

enum InvoiceStatus: int
{
    case Open = 0;
    case Paid = 1;
}
