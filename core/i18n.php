<?php
declare(strict_types=1);

/** PaySlip.tech is English only. These helpers stay so views keep one place to change wording. */
function lang(): string
{
    return 'en';
}

function t(string $text, ?string $lang = null): string
{
    return $text;
}

function tp(string $text, string $lang = 'en'): string
{
    return $text;
}
