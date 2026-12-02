<?php

namespace App\Http\Controllers;

use App\Enums\TransferDirection;
use App\Exceptions\TransferConflictException;
use App\Http\Requests\StoreTransferRequest;
use App\Http\Resources\TransferResource;
use App\Models\Player;
use App\Models\Transfer;
use App\Services\TransferService;
use Illuminate\Http\JsonResponse;
use Throwable;

class TransferController extends Controller
{
    public function __construct(private readonly TransferService $transferService)
    {
    }

    /**
     * @param StoreTransferRequest $request
     * @return JsonResponse
     * @throws TransferConflictException
     * @throws Throwable
     */
    public function store(StoreTransferRequest $request): JsonResponse
    {
        $player = Player::query()->where('username', $request->validated('username'))->firstOrFail();

        $transfer = $this->transferService->submit(
            $player,
            $request->validated('transfer_no'),
            (string)$request->validated('amount'),
            TransferDirection::from($request->validated('direction')),
        );

        return TransferResource::make($transfer->load('player:id,username'))
            ->response()
            ->setStatusCode($transfer->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * @param string $transferNo
     * @return TransferResource
     */
    public function show(string $transferNo): TransferResource
    {
        return TransferResource::make(
            Transfer::query()
                ->with('player:id,username')
                ->where('transfer_no', $transferNo)
                ->firstOrFail()
        );
    }
}
