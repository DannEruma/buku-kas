<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TransactionAudit extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'transaction_id',
        'action',
        'old_values',
        'new_values',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }
}
