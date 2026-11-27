<?php

declare(strict_types=1);

namespace App\Support\Files;

/**
 * Lifecycle of a stored file (§10.11.4). Only Active files can be downloaded. Malware-scan states are added with
 * the scanner adapter (§10.11.12, Prompt 31/40); deletion follows the retention class (Prompt 13).
 */
enum FileLifecycle: string
{
    case Active = 'active';
    case Archived = 'archived';
    case Deleted = 'deleted';
}
