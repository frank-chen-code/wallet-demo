<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Player extends Model
{
    use HasFactory;

    protected $fillable = [
        'username',
        'balance',
        'transfer_no',
        'vendor',
        'direction',
        'amount',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:2',
        ];
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(Transfer::class, 'player_id', 'id');
    }
}
