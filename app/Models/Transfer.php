<?php

namespace App\Models;

use App\Enums\TransferDirection;
use App\Enums\TransferStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transfer extends Model
{
    protected $fillable = [
        'transfer_no',
        'player_id',
        'vendor',
        'direction',
        'amount',
        'status',
        'check_attempts',
        'next_check_at',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'direction'      => TransferDirection::class,
            'amount'         => 'decimal:2',
            'next_check_at'  => 'datetime',
            'status'         => TransferStatus::class,
            'check_attempts' => 'integer',
        ];
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'player_id', 'id');
    }
}
