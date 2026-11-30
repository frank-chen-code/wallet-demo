<?php

namespace App\Vendors;

use App\Enums\TransferDirection;
use App\Enums\TransferOutcome;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class MockVendorAdapter implements VendorAdapter
{
    private const CODE_OK = 0;
    private const CODE_REJECTED = 1001;

    /**
     * @param string $username
     * @param string $transferNo
     * @param string $amount
     * @return VendorResult
     * @throws \Exception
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
     * @throws \Exception
     */
    public function transferOut(string $username, string $transferNo, string $amount): VendorResult
    {
        return $this->transfer(TransferDirection::Out, $username, $transferNo, $amount);
    }

    /**
     * @param string $transferNo
     * @return VendorResult
     * @throws \Exception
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

        return new  VendorResult(TransferOutcome::Unknown, '查單結果未明' . $response->body());
    }

    /**
     * @param TransferDirection $direction
     * @param string $username
     * @param string $transferNo
     * @param string $amount
     * @return VendorResult
     * @throws \Exception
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
     * @param string $httpMethod
     * @param string $route
     * @param array $params
     * @return Response|null
     * @throws \Exception
     */
    private function sendRequest(string $httpMethod, string $route, array $params = []): ?Response
    {
        try {
            $response = Http::baseUrl(config('services.mock_vendor.base_url'))
                ->timeout((int)config('services.mock_vendor.timeout'))
                ->acceptJson()
                ->send($httpMethod, $route, $httpMethod === 'GET' ? [] : ['json' => $params]);
        } catch (ConnectionException) {
            return null;
        }

        return $response->successful() ? $response : null;
    }

    /**
     * @param array $body
     * @return bool
     */
    private function checkResponseSuccess(array $body): bool
    {
        return ($body['code'] ?? null) === self::CODE_OK;
    }
}
