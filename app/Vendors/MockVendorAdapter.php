<?php

namespace App\Vendors;

use App\Enums\TransferDirection;
use App\Enums\TransferOutcome;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MockVendorAdapter implements VendorAdapter
{
    private const CODE_OK = 0;
    private const CODE_REJECTED = 1001;

    /**
     * @param string $username
     * @param string $transferNo
     * @param string $amount
     * @return VendorResult
     */
    public function transferIn(string $username, string $transferNo, string $amount): VendorResult
    {
        return $this->transfer(TransferDirection::In, $username, $transferNo, $amount);
    }

    /**
     * @param string $username
     * @param string $transferNo
     * @param string $amount
     * @return VendorResult
     */
    public function transferOut(string $username, string $transferNo, string $amount): VendorResult
    {
        return $this->transfer(TransferDirection::Out, $username, $transferNo, $amount);
    }

    /**
     * @param string $transferNo
     * @return VendorResult
     */
    public function checkTransfer(string $transferNo): VendorResult
    {
        $response = $this->sendRequest('GET', "transfers/{$transferNo}");
        if ($response === null) {
            return new VendorResult(TransferOutcome::Unknown, '查單連線失敗或逾時');
        }

        $body = $response->json() ?? [];
        if ($this->checkResponseSuccess($body) && array_key_exists('data', $body)) {
            if ($body['data'] === null) {
                return new VendorResult(TransferOutcome::Failed, '廠商確認查無此單');
            }

            if (($body['data']['transfer_no'] ?? null) === $transferNo) {
                return new VendorResult(TransferOutcome::Success);
            }
        }

        return new VendorResult(TransferOutcome::Unknown, '查單結果未明' . $response->body());
    }

    /**
     * @param TransferDirection $direction
     * @param string $username
     * @param string $transferNo
     * @param string $amount
     * @return VendorResult
     */
    private function transfer(TransferDirection $direction, string $username, string $transferNo, string $amount): VendorResult
    {
        $response = $this->sendRequest('POST', 'transfers', [
            'transfer_no' => $transferNo,
            'username'    => $username,
            'amount'      => $amount,
            'direction'   => $direction->value,
        ]);

        if ($response === null) {
            return new VendorResult(TransferOutcome::Unknown, '轉帳連線失敗或逾時');
        }

        $body = $response->json() ?? [];

        return match ($body['code'] ?? null) {
            self::CODE_OK => new VendorResult(TransferOutcome::Success),
            self::CODE_REJECTED => new VendorResult(TransferOutcome::Failed, $body['message'] ?? '廠商拒絕'),
            default => new VendorResult(TransferOutcome::Unknown, '轉帳結果未明：' . $response->body()),
        };
    }

    /**
     *   發送請求；任何原因拿不到正常回應（連線失敗、逾時、非 2xx、其他例外）都回傳 null，
     *   交給呼叫端判為 Unknown。轉接層不讓例外往外拋，避免上層扣款後流程中斷、單據卡在 pending。
     *
     * @param string $httpMethod
     * @param string $route
     * @param array $params
     * @return Response|null
     */
    private function sendRequest(string $httpMethod, string $route, array $params = []): ?Response
    {
        try {
            $response = Http::baseUrl(config('services.mock_vendor.base_url'))
                ->timeout((int)config('services.mock_vendor.timeout'))
                ->acceptJson()
                ->send($httpMethod, $route, $httpMethod === 'GET' ? [] : ['json' => $params]);
        } catch (\Exception $e) {
            Log::warning('MockVendor 請求失敗', [
                'method'    => $httpMethod,
                'route'     => $route,
                'exception' => $e->getMessage(),
            ]);

            return null;
        }

        return $response->successful() ? $response : null;
    }

    private function checkResponseSuccess(array $body): bool
    {
        return ($body['code'] ?? null) === self::CODE_OK;
    }
}
