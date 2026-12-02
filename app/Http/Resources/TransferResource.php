<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransferResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'transfer_no'   => $this->transfer_no,
            'username'      => $this->whenLoaded('player', fn() => $this->player->username),
            'direction'     => $this->direction->value,
            'amount'        => $this->amount,
            'status'        => $this->status->value,
            'message'       => $this->last_error,
            'next_check_at' => $this->next_check_at?->toIso8601String(),
            'created_at'    => $this->created_at?->toIso8601String(),
        ];
    }
}
