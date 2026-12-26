<?php

namespace Shree\AdminTables\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/** A table without a key column says so, or the list would sort by an `id` that is not there, and saving would look for one. */
class Hit extends Model
{
    protected $table = 'friends';

    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
