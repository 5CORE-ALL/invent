<?php

namespace App\SocialMedia\Studio\Drivers;

/** Connected for analytics; TikTok only enables the Content Posting API after an app audit. */
class TikTokDriver extends StudioDriver
{
    public function platform(): string
    {
        return 'tiktok';
    }

    public function capabilities(): array
    {
        $caps = parent::capabilities();
        $caps['note'] = 'Connected for analytics. Publishing needs TikTok\'s Content Posting API audit, then a driver can be switched on.';

        return $caps;
    }
}
