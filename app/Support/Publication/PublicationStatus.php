<?php

declare(strict_types=1);

namespace App\Support\Publication;

enum PublicationStatus: string
{
    case Published = 'published';
    case Unpublished = 'unpublished';
    /**
     * Withdrawn from public view while the school is cancelled (D-22, §15.6, Prompt 13). Not read by public pages;
     * restored to Published, unchanged, when the school is reactivated ("its approved profile and website are
     * restored").
     */
    case Suspended = 'suspended';
}
