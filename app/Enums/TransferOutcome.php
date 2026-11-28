<?php

namespace App\Enums;

enum TransferOutcome
{
    case Success;
    case Failed;
    case Unknown;
}
