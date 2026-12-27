<?php

namespace Shree\AdminTables\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Rows with an order of their own, and one column of each kind. */
class Banner extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $hidden = ['internal_note'];

    protected $casts = ['pin' => 'encrypted', 'options' => 'array'];

    public static function getStatusAll(): array
    {
        return [
            ['id' => 0, 'name' => 'Hidden', 'class' => 'secondary'],
            ['id' => 1, 'name' => 'Shown', 'class' => 'success'],
            ['id' => 2, 'name' => 'Planned', 'class' => 'info'],
        ];
    }

    public static function makeTable(): void
    {
        Schema::dropIfExists('banners');
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->unsignedTinyInteger('status')->default(0);
            $table->integer('position')->nullable();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->decimal('price', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('body')->nullable();
            $table->json('options')->nullable();
            $table->string('internal_note')->nullable();
            $table->string('pin')->nullable();
            $table->string('api_token')->nullable();
            $table->date('shown_on')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }
}
