<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @mixin \Illuminate\Database\Eloquent\Builder
 */
class OrderImportFile extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['notes' => 'array', 'extraction' => 'array'];

    public function orders(): HasMany
    {
        return $this->hasMany(OrderImportOrder::class);
    }
}
