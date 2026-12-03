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

    /**
     * 與資料表預設值一致，讓剛建立、尚未重新讀取的 Model 也有正確的初始值。
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'check_attempts' => 0,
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
