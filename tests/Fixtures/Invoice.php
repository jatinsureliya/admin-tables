<?php

namespace Shree\AdminTables\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Shree\AdminTables\HasLists;

/** A payment, written the way our apps write their models. */
class Invoice extends Model
{
    use HasLists;

    public const STATUS_OPEN = 0;

    public const STATUS_PAID = 1;

    protected $table = 'payments';

    protected $casts = ['updated_at' => 'datetime'];

    public function getStatus(): array
    {
        return $this->listed('status');
    }

    public static function getStatusAll(): Collection
    {
        return collect([
            ['id' => static::STATUS_OPEN, 'identifier' => 'open', 'name' => 'Open', 'class' => 'warning'],
            ['id' => static::STATUS_PAID, 'identifier' => 'paid', 'name' => 'Paid & <b>done</b>', 'class' => 'success'],
        ]);
    }

    /** As a plain array, with text ids. */
    public static function getPayMethodAll(): array
    {
        return [
            ['id' => 'cash', 'name' => 'Cash', 'class' => 'info'],
            ['id' => 'bank', 'name' => 'Bank', 'class' => 'primary'],
        ];
    }
}
