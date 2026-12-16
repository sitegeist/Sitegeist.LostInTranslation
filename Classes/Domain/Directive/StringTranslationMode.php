<?php

declare(strict_types=1);

namespace Sitegeist\LostInTranslation\Domain\Directive;

enum StringTranslationMode: string
{
    case Plain = 'plain';
    case Html = 'html';
}
