<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    public const CATEGORIES = [
        'expense' => ['Makanan', 'Transportasi', 'Belanja', 'Tagihan', 'Kesehatan', 'Lainnya'],
        'income' => ['Gaji', 'Freelance', 'Bonus', 'Hadiah', 'Lainnya'],
    ];

    protected $fillable = [
        'type',
        'title',
        'amount',
        'category',
        'transaction_date',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'transaction_date' => 'date:Y-m-d',
        ];
    }
}
