<?php

namespace App\Vendors;

use App\Enums\TransferOutcome;

readonly class VendorResult
{
    /**
     * Create a new class instance.
     */
    public function __construct(public TransferOutcome $outcome, public ?string $message = null) {}
}
