<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @mixin \Illuminate\Database\Eloquent\Builder
 */
class OrderImportOrder extends Model
{
    public const OPEN = ['ready', 'review'];

    protected $guarded = ['id'];

    protected $casts = [
        'order_date' => 'date:Y-m-d',
        'lines' => 'array',
        'reading_issues' => 'array',
        'issues' => 'array',
        'imported_at' => 'datetime',
    ];

    public function file(): BelongsTo
    {
        return $this->belongsTo(OrderImportFile::class, 'order_import_file_id');
    }

    public function isBlocked(): bool
    {
        return in_array('block', array_column($this->issues ?? [], 'level'), true);
    }
}
