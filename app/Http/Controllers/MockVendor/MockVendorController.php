<?php

namespace App\Http\Controllers\MockVendor;

use App\Enums\TransferDirection;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class MockVendorController extends Controller
{
    public const CODE_OK = 0;
    public const CODE_RATE_LIMITED = 104;
    public const CODE_REJECTED = 1001;

    /**
     * 假設遊戲商：模擬一家外部遊戲商的轉帳API，用特定金額觸發各種異常情境。
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function transfer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'transfer_no' => ['required', 'string', 'max:64'],
            'username'    => ['required', 'string', 'max:30'],
            'amount'      => ['required', 'numeric', 'gt:0'],
            'direction'   => ['required', Rule::enum(TransferDirection::class)],
        ]);

        $transferNo = $validated['transfer_no'];
        $amount     = number_format((float)$validated['amount'], 2, '.', '');

        $existing = Cache::get($this->transferKey($transferNo));
        if ($existing !== null) {
            return $this->reply(self::CODE_OK, 'OK', $existing);
        }

        if ($amount === '444.00') {
            return $this->reply(self::CODE_REJECTED, 'Rejected by Vendor');
        }

        if ($amount === '666.00') {
            sleep(5);
            return $this->reply(self::CODE_REJECTED, 'Rejected by Vendor');
        }

        $record = [
            'transfer_no' => $transferNo,
            'username'    => $validated['username'],
            'amount'      => $amount,
            'direction'   => $validated['direction'],
            'created_at'  => now()->toDateTimeString(),
        ];

        Cache::put($this->transferKey($transferNo), $record, now()->addDay());

        if (in_array($amount, ['555.00', '777.00'], true)) {
            sleep(5);
        }

        return $this->reply(self::CODE_OK, 'OK', $record);
    }

    /**
     * @param string $transferNo
     * @return JsonResponse
     */
    public function show(string $transferNo): JsonResponse
    {
        $record = Cache::get($this->transferKey($transferNo));
        if ($record !== null && $record['amount'] === '777.00') {
            Cache::add($this->checkKey($transferNo), 0, now()->addDay());
            $checks = Cache::increment($this->checkKey($transferNo));

            if ($checks <= 2) {
                return response()->json([
                    'code'    => self::CODE_RATE_LIMITED,
                    'message' => 'Too many requests',
                ]);
            }
        }

        return $this->reply(self::CODE_OK, 'OK', $record);
    }

    /**
     * @param string $transferNo
     * @return string
     */
    private function transferKey(string $transferNo): string
    {
        return "mock_vendor:transfer:{$transferNo}";
    }

    /**
     * @param int $code
     * @param string $message
     * @param array|null $data
     * @return JsonResponse
     */
    private function reply(int $code, string $message, ?array $data = null)
    {
        return response()->json([
            'code'    => $code,
            'message' => $message,
            'data'    => $data,
        ]);
    }

    /**
     * @param string $transferNo
     * @return string
     */
    private function checkKey(string $transferNo): string
    {
        return "mock_vendor:check:{$transferNo}";
    }
}
