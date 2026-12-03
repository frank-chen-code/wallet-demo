<?php

namespace App\Services;

use App\Enums\TransferDirection;
use App\Enums\TransferOutcome;
use App\Enums\TransferStatus;
use App\Exceptions\InsufficientBalanceException;
use App\Models\Player;
use App\Models\Transfer;
use App\Vendors\VendorAdapter;
use App\Vendors\VendorResult;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use App\Exceptions\TransferConflictException;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * 轉帳流程：負責我方錢包的扣款、退款與入帳，並依廠商結果更新轉帳狀態。
 */
class TransferService
{
    /** 查單上限：超過就停止自動查單，交給人工確認 */
    private const MAX_CHECK_ATTEMPTS = 5;

    /** 每次查單前要等待的秒數，依已查次數遞增（退避） */
    private const RETRY_DELAYS_SECONDS = [30, 60, 120, 300, 600];

    public function __construct(private readonly VendorAdapter $vendor)
    {
    }

    /**
     * 轉入遊戲商：先扣我方錢包，再通知廠商；廠商確定失敗才退回。
     *
     * @param Player $player
     * @param string $transferNo
     * @param string $amount
     * @return Transfer
     * @throws Throwable
     */
    public function transferIn(Player $player, string $transferNo, string $amount): Transfer
    {
        // ① 扣款和建立紀錄放在同一個資料庫交易：要嘛都成功，要嘛都不算
        $transfer = DB::transaction(function () use ($player, $transferNo, $amount): Transfer {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);

            if (BigDecimal::of($lockedPlayer->balance)->isLessThan($amount)) {
                throw new InsufficientBalanceException;
            }

            $lockedPlayer->decrement('balance', $amount);

            return $lockedPlayer->transfers()->create([
                'transfer_no' => $transferNo,
                'vendor'      => 'mock',
                'direction'   => TransferDirection::In,
                'amount'      => $amount,
                'status'      => TransferStatus::Pending,
            ]);
        });

        // ② 交易結束後才呼叫廠商
        $result = $this->vendor->transferIn($player->username, $transferNo, $amount);

        // ③ 依結果收尾
        return $this->applyResult($transfer, $result);
    }

    /**
     * @param Player $player
     * @param string $transferNo
     * @param string $amount
     * @return Transfer
     * @throws Throwable
     */
    public function transferOut(Player $player, string $transferNo, string $amount): Transfer
    {

        // 刻意: 轉出不上鎖、不包交易。這一步只新增一筆紀錄，不讀也不改餘額，沒有「先讀再寫」的空隙需要保護；
        // 真正加錢在 complete() 的 increment()，那是一條 balance = balance + ? 的 SQL，由資料庫原子執行，
        // 與同一玩家的其他轉入、轉出同時發生也不會遺失更新。在這裡上鎖反而會讓同一玩家的其他操作白白等待，
        // 而且鎖會在呼叫廠商前就釋放，保護不到後面的加錢步驟。
        // 改前提: 若轉出改成「先查遊戲錢包餘額再全部轉出」，或要限制同一玩家在同一廠商只能有一筆進行中的轉帳，
        // 需要的是以 (vendor, player) 為範圍的 Cache::lock，不是鎖 players 這一列。
        $transfer = $player->transfers()->create([
            'transfer_no' => $transferNo,
            'vendor'      => 'mock',
            'direction'   => TransferDirection::Out,
            'amount'      => $amount,
            'status'      => TransferStatus::Pending,
        ]);

        $result = $this->vendor->transferOut($player->username, $transferNo, $amount);

        return $this->applyResult($transfer, $result);
    }

    /**
     * 依廠商結果更新轉帳。
     *
     * @param Transfer $transfer
     * @param VendorResult $result
     * @return Transfer
     * @throws Throwable
     */
    public function applyResult(Transfer $transfer, VendorResult $result): Transfer
    {
        match ($result->outcome) {
            TransferOutcome::Success => $this->complete($transfer),
            TransferOutcome::Failed => $this->fail($transfer, $result->message),
            TransferOutcome::Unknown => $this->markProcessing($transfer, $result->message),
        };

        return $transfer->refresh();
    }

    /**
     * @param Transfer $transfer
     * @return void
     * @throws Throwable
     */
    private function complete(Transfer $transfer): void
    {
        DB::transaction(function () use ($transfer): void {
            if (!$this->close($transfer, TransferStatus::Success)) {
                return;
            }

            // 轉出成功：錢回到我方錢包
            if ($transfer->direction === TransferDirection::Out) {
                Player::query()->whereKey($transfer->player_id)->increment('balance', $transfer->amount);
            }
        });
    }

    /**
     * @param Transfer $transfer
     * @param string|null $message
     * @return void
     * @throws Throwable
     */
    private function fail(Transfer $transfer, ?string $message): void
    {
        DB::transaction(function () use ($transfer, $message): void {
            if (!$this->close($transfer, TransferStatus::Failed, $message)) {
                return;
            }

            // 轉入失敗：退回當初扣的錢
            if ($transfer->direction === TransferDirection::In) {
                Player::query()->whereKey($transfer->player_id)->increment('balance', $transfer->amount);
            }
        });
    }

    /**
     * @param Transfer $transfer
     * @param string|null $message
     * @return void
     */
    private function markProcessing(Transfer $transfer, ?string $message): void
    {
        $reachedLimit = $transfer->check_attempts >= self::MAX_CHECK_ATTEMPTS;

        if ($reachedLimit) {
            Log::warning('轉帳已達重查上限，需人工確認', [
                'transfer_no'    => $transfer->transfer_no,
                'check_attempts' => $transfer->check_attempts,
                'last_error'     => $message,
            ]);
        }

        Transfer::query()
            ->whereKey($transfer->id)
            ->whereIn('status', [TransferStatus::Pending, TransferStatus::Processing])
            ->update([
                'status'        => TransferStatus::Processing,
                'last_error'    => $reachedLimit ? "已達重查上限，需人工確認。最後結果：{$message}" : $message,
                'next_check_at' => $reachedLimit
                    ? null
                    : now()->addSeconds(self::RETRY_DELAYS_SECONDS[$transfer->check_attempts]),
            ]);
    }

    /**
     * 把未結案的轉帳改成最終狀態。回傳 false 代表已經被結案過，呼叫端不可以再動錢。
     *
     * @param Transfer $transfer
     * @param TransferStatus $status
     * @param string|null $message
     * @return bool
     */
    private function close(Transfer $transfer, TransferStatus $status, ?string $message = null): bool
    {
        return Transfer::query()
                ->whereKey($transfer->id)
                ->whereIn('status', [TransferStatus::Pending, TransferStatus::Processing])
                ->update([
                    'status'        => $status,
                    'last_error'    => $message,
                    'next_check_at' => null,
                ]) === 1;
    }

    /**
     * API 的進入點：同一個單號只會執行一次，重送時回傳第一次的結果；單號相同但內容不同則拒絕。
     *
     * @param Player $player
     * @param string $transferNo
     * @param string $amount
     * @param TransferDirection $direction
     * @return Transfer
     * @throws Throwable
     * @throws TransferConflictException
     */
    public function submit(Player $player, string $transferNo, string $amount, TransferDirection $direction): Transfer
    {
        $existing = Transfer::query()->where('transfer_no', $transferNo)->first();
        if ($existing !== null) {
            return $this->ensureSameRequest($existing, $player, $amount, $direction);
        }

        try {
            return $direction === TransferDirection::In
                ? $this->transferIn($player, $transferNo, $amount)
                : $this->transferOut($player, $transferNo, $amount);
        } catch (UniqueConstraintViolationException) {
            // 兩個相同單號的請求同時進來：查詢時都還沒有紀錄，後寫入的那個會被 unique 約束擋下
            $existing = Transfer::query()->where('transfer_no', $transferNo)->firstOrFail();

            return $this->ensureSameRequest($existing, $player, $amount, $direction);
        }
    }

    /**
     * @param Transfer $existing
     * @param Player $player
     * @param string $amount
     * @param TransferDirection $direction
     * @return Transfer
     * @throws TransferConflictException
     * @throws MathException
     */
    private function ensureSameRequest(Transfer $existing, Player $player, string $amount, TransferDirection $direction): Transfer
    {
        $isSameRequest = $existing->player_id === $player->id
            && $existing->direction === $direction
            && BigDecimal::of($existing->amount)->isEqualTo($amount);

        if (!$isSameRequest) {
            throw new TransferConflictException;
        }

        return $existing;
    }

    /**
     * 查單排程的進入點：向廠商查詢結果，再依結果結案或排定下次查單。
     *
     * @param Transfer $transfer
     * @return Transfer
     * @throws Throwable
     */
    public function recheck(Transfer $transfer): Transfer
    {
        $result = $this->vendor->checkTransfer($transfer->transfer_no);

        $transfer->increment('check_attempts');

        return $this->applyResult($transfer, $result);
    }
}
