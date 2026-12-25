<?php

namespace Shree\AdminTables\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Member extends Model
{
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function friends(): BelongsToMany
    {
        return $this->belongsToMany(Friend::class, 'friends', 'member_id', 'friend_id');
    }
}
