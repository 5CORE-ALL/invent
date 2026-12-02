<?php

namespace App\Console\Commands;

use App\Models\SocialMediaAccount;
use App\SocialMedia\Studio\StudioInbox;
use App\SocialMedia\Studio\StudioPublisher;
use App\SocialMedia\Studio\StudioRegistry;
use Illuminate\Console\Command;

class SocialStudioRunCommand extends Command
{
    protected $signature = 'social-studio:run {--publish : Publish posts whose scheduled time has come} {--inbox : Pull new comments into the inbox}';

    protected $description = 'Social Studio background work: publish due posts and refresh the comment inbox';

    public function handle(StudioPublisher $publisher, StudioInbox $inbox, StudioRegistry $registry): int
    {
        $all = ! $this->option('publish') && ! $this->option('inbox');

        if ($all || $this->option('publish')) {
            $this->info('Published '.$publisher->publishDue().' due post(s).');
        }

        if ($all || $this->option('inbox')) {
            $synced = 0;
            SocialMediaAccount::query()
                ->whereIn('platform', $registry->platforms())
                ->where('status', '!=', 'disconnected')
                ->get()
                ->each(function (SocialMediaAccount $account) use ($inbox, &$synced) {
                    $result = $inbox->sync($account);
                    $synced += $result['synced'];
                    if ($result['error']) {
                        $this->warn($account->account_name.': '.$result['error']);
                    }
                });
            $this->info('Inbox refreshed ('.$synced.' comment(s) seen).');
        }

        return self::SUCCESS;
    }
}
