<?php

declare(strict_types=1);

namespace App\Support\Publication;

enum PublicationStatus: string
{
    case Published = 'published';
    case Unpublished = 'unpublished';
}
