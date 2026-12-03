<?php

namespace App\Console\Commands;

use App\Enums\TransferStatus;
use App\Models\Transfer;
use App\Services\TransferService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('transfers:check-pending {--limit=50 : 每次最多處理幾筆}')]
#[Description('查詢結果未明的轉帳，依廠商結果結案或排定下次查單')]
class CheckPendingTransfers extends Command
{
    public function handle(TransferService $transferService): int
    {
        $transfers = Transfer::query()
            ->where(function (Builder $query) {
                $query
                    // 結果未明、到了該查單的時間
                    ->where(function (Builder $query) {
                        $query->where('status', TransferStatus::Processing)
                            ->whereNotNull('next_check_at')
                            ->where('next_check_at', '<=', now());
                    })
                    // 流程中斷而卡住的單：正常流程幾秒內就會離開pending
                    ->orWhere(function (Builder $query) {
                        $query->where('status', TransferStatus::Pending)
                            ->where('created_at', '<=', now()->subMinutes(2));
                    });
            })
            ->orderBy('id')
            ->limit((int)$this->option('limit'))
            ->get();

        foreach ($transfers as $transfer) {
            $checked = $transferService->recheck($transfer);
            $this->line("{$checked->transfer_no}：{$checked->status->value}（已查 {$checked->check_attempts} 次）");
        }

        $this->info("本次共處理 {$transfers->count()} 筆");

        return self::SUCCESS;
    }
}
