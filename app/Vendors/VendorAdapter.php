<?php

namespace App\Vendors;

interface VendorAdapter
{
    public function transferIn(string $username, string $transferNo, string $amount): VendorResult;

    public function transferOut(string $username, string $transferNo, string $amount): VendorResult;

    public function checkTransfer(string $transferNo): VendorResult;
}
