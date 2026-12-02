<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

class TransferConflictException extends Exception
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => '交易單號已存在，且內容與原請求不同'], 409);
    }
}
