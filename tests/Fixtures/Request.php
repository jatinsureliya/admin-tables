<?php

namespace Shree\AdminTables\Tests\Fixtures;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Awkward for make:admin-table: a class name that a controller uses itself, and values that need columns a list leaves out. */
class Request extends Model
{
    /** @var array<int, string> */
    public static array $hides = [];

    public $timestamps = false;

    protected $guarded = [];

    protected $appends = ['summary'];

    protected $with = ['member'];

    protected $casts = ['note' => MyEncryptedText::class, 'paid_on' => 'date'];

    public function getHidden()
    {
        return [...parent::getHidden(), ...self::$hides];
    }

    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    public function getSummaryAttribute(): string
    {
        return $this->short($this->body);
    }

    private function short(string $text): string
    {
        return substr($text, 0, 10);
    }

    public static function makeTable(): void
    {
        Schema::dropIfExists('requests');
        Schema::create('requests', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->unsignedBigInteger('member_id')->nullable();
            $table->text('body')->nullable();
            $table->string('note')->nullable();
            $table->string("it's")->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->date('paid_on')->nullable();
        });
    }
}

class MyEncryptedText implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return $value;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return $value;
    }
}
