<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MouPaymentSchedule extends Model
{
    protected $fillable = [
        'mou_id',
        'period_number',
        'label',
        'issue_date',
        'due_date',
        'amount',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'due_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function mou(): BelongsTo
    {
        return $this->belongsTo(Mou::class);
    }
}
