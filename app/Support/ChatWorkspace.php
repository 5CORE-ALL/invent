<?php

namespace App\Support;

use App\Models\ChatChannel;
use App\Models\ChatChannelMember;
use App\Models\ChatMessage;
use App\Models\ChatMessageArchive;
use App\Models\ChatNotificationPref;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ChatWorkspace
{
    public const BOT_NAME = '5 Core Bot';

    public const BOT_HANDLE = '@invent';

    public const BOT_AVATAR = 'assets/images/5core-bot-logo.png';

    public static function botDisplayName(?string $stored = null): string
    {
        $stored = trim((string) $stored);
        if ($stored === '' || in_array(strtolower($stored), ['@invent', 'invent', 'invent bot', 'inventbot'], true)) {
            return self::BOT_NAME;
        }

        return $stored;
    }

    public static function botAvatarUrl(): string
    {
        return asset(self::BOT_AVATAR);
    }

    public const ATTACH_MAX_KB = 10240;

    /** @var list<string> */
    public const ATTACH_EXT = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'txt', 'csv', 'xlsx', 'xls', 'doc', 'docx', 'zip'];

    /**
     * @return list<array{name: string, slug: string, topic: string}>
     */
    public static function defaultPublicChannels(): array
    {
        return [
            ['name' => 'general', 'slug' => 'general', 'topic' => 'Company-wide chat'],
            ['name' => 'ops', 'slug' => 'ops', 'topic' => 'Operations and daily work'],
        ];
    }

    public static function tablesReady(): bool
    {
        return Schema::hasTable('chat_channels')
            && Schema::hasTable('chat_channel_members')
            && Schema::hasTable('chat_messages');
    }

    public static function activeUsersQuery()
    {
        $query = User::query()->where('is_active', true);
        if (Schema::hasColumn('users', 'deactivated_at')) {
            $query->whereNull('deactivated_at');
        }

        return $query;
    }

    public static function canManageChannels(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if (SuperAdminAccess::is($user) || SuperAdminAccess::isRoleAdmin($user) || SuperAdminAccess::isTaskAdmin($user)) {
            return true;
        }

        return $user->isDirector();
    }

    public static function canInspectOther(?User $viewer): bool
    {
        if (! $viewer) {
            return false;
        }

        if (SuperAdminAccess::is($viewer) || SuperAdminAccess::isTaskAdmin($viewer) || $viewer->isDirector()) {
            return true;
        }

        $email = strtolower(trim((string) $viewer->email));

        return in_array($email, ['software5@5core.com', 'president@5core.com'], true);
    }

    public static function bootstrap(User $user): void
    {
        if (! self::tablesReady()) {
            return;
        }

        foreach (self::defaultPublicChannels() as $def) {
            $channel = ChatChannel::query()->firstOrCreate(
                ['slug' => $def['slug']],
                [
                    'type' => ChatChannel::TYPE_PUBLIC,
                    'name' => $def['name'],
                    'topic' => $def['topic'],
                    'created_by' => $user->id,
                ]
            );
            self::ensureMember($channel, (int) $user->id);
        }

        self::botInboxFor($user);
    }

    public static function syncPublicMembers(): void
    {
        if (! self::tablesReady()) {
            return;
        }

        $userIds = self::activeUsersQuery()->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($userIds === []) {
            return;
        }

        $defaultSlugs = array_values(array_filter(array_map(
            static fn ($def) => (string) ($def['slug'] ?? ''),
            self::defaultPublicChannels()
        )));
        $channels = ChatChannel::query()
            ->where('type', ChatChannel::TYPE_PUBLIC)
            ->where('is_archived', false)
            ->when($defaultSlugs !== [], fn ($q) => $q->whereIn('slug', $defaultSlugs))
            ->get();

        foreach ($channels as $channel) {
            $existing = $channel->members()->pluck('user_id')->map(fn ($id) => (int) $id)->all();
            $missing = array_values(array_diff($userIds, $existing));
            $now = now();
            $rows = [];
            foreach ($missing as $userId) {
                $rows[] = [
                    'channel_id' => $channel->id,
                    'user_id' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            if ($rows !== []) {
                ChatChannelMember::query()->insert($rows);
            }
        }
    }

    public static function ensureMember(ChatChannel $channel, int $userId): ChatChannelMember
    {
        return ChatChannelMember::query()->firstOrCreate(
            [
                'channel_id' => $channel->id,
                'user_id' => $userId,
            ],
            []
        );
    }

    public static function botInboxFor(User $user): ChatChannel
    {
        $slug = 'invent-bot-'.$user->id;
        $channel = ChatChannel::query()->firstOrCreate(
            ['slug' => $slug],
            [
                'type' => ChatChannel::TYPE_BOT,
                'name' => self::BOT_NAME,
                'topic' => 'Daily DAR and overdue reminders, plus @invent commands',
                'created_by' => $user->id,
            ]
        );
        if ($channel->name !== self::BOT_NAME) {
            $channel->name = self::BOT_NAME;
            $channel->save();
        }
        self::ensureMember($channel, (int) $user->id);

        ChatMessage::query()
            ->where('channel_id', $channel->id)
            ->where('is_bot', true)
            ->where(function ($q) {
                $q->where('body', 'like', '%/task Buy packing tape%')
                    ->orWhere('body', 'like', "Hi — I'm @invent%")
                    ->orWhere('body', 'like', 'Unknown command%')
                    ->orWhere('body', 'like', 'Commands:%');
            })
            ->delete();

        $welcome = ChatMessage::query()
            ->where('channel_id', $channel->id)
            ->where('command', 'welcome')
            ->first();
        if ($welcome) {
            if ($welcome->body !== InventChatBot::welcomeText()) {
                $welcome->body = InventChatBot::welcomeText();
                $welcome->save();
            }
        } else {
            $hasMessage = ChatMessage::query()->where('channel_id', $channel->id)->exists();
            if (! $hasMessage) {
                ChatMessage::query()->create([
                    'channel_id' => $channel->id,
                    'user_id' => null,
                    'is_bot' => true,
                    'bot_name' => self::BOT_NAME,
                    'body' => InventChatBot::welcomeText(),
                    'command' => 'welcome',
                ]);
            }
        }

        return $channel;
    }

    public static function dmBetween(User $a, User $b): ChatChannel
    {
        $left = min((int) $a->id, (int) $b->id);
        $right = max((int) $a->id, (int) $b->id);
        $key = $left.':'.$right;

        $channel = ChatChannel::query()->firstOrCreate(
            ['dm_key' => $key],
            [
                'type' => ChatChannel::TYPE_DM,
                'name' => $a->name.' · '.$b->name,
                'created_by' => $a->id,
            ]
        );

        self::ensureMember($channel, (int) $a->id);
        self::ensureMember($channel, (int) $b->id);

        return $channel;
    }

    /**
     * @param  list<int>  $memberIds
     */
    public static function createGroup(User $creator, array $memberIds, ?string $name = null): ChatChannel
    {
        $ids = array_values(array_unique(array_merge([(int) $creator->id], array_map('intval', $memberIds))));
        $ids = array_values(array_filter($ids, fn ($id) => $id > 0));
        if (count($ids) < 2) {
            abort(422, 'Pick at least one teammate.');
        }

        if (count($ids) === 2) {
            $other = User::query()->findOrFail($ids[0] === (int) $creator->id ? $ids[1] : $ids[0]);

            return self::dmBetween($creator, $other);
        }

        $people = User::query()->whereIn('id', $ids)->get(['id', 'name']);
        $label = trim((string) $name);
        if ($label === '') {
            $label = $people->pluck('name')->map(fn ($n) => explode(' ', trim((string) $n))[0] ?? $n)->take(4)->implode(', ');
        }

        $channel = ChatChannel::query()->create([
            'type' => ChatChannel::TYPE_GROUP,
            'name' => $label,
            'created_by' => $creator->id,
        ]);

        $now = now();
        $rows = [];
        foreach ($ids as $id) {
            $rows[] = [
                'channel_id' => $channel->id,
                'user_id' => $id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        ChatChannelMember::query()->insert($rows);

        $others = array_values(array_filter($ids, static fn ($id) => $id !== (int) $creator->id));
        $added = self::formatNameList(
            User::query()->whereIn('id', $others)->orderBy('name')->pluck('name')->all()
        );
        self::postSystemNotice(
            $channel,
            $creator->name.' created this group'.($added !== '' ? ' and added '.$added : ''),
            'group'
        );

        return $channel;
    }

    /**
     * Task chats are stored as "#123 Title". Show "Group · Title" instead (no task id).
     */
    public static function taskLabel(string $storedName, ?string $group): string
    {
        $title = trim((string) preg_replace('/^#\d+\s*/', '', $storedName));
        $group = trim((string) $group);

        if ($group === '') {
            return $title !== '' ? $title : $storedName;
        }

        return $title !== '' ? $group.' · '.$title : $group;
    }

    public static function taskLabelFor(ChatChannel $channel): string
    {
        $group = null;
        if ($channel->task_id) {
            $group = Task::query()->where('id', $channel->task_id)->value('group');
        }

        return self::taskLabel((string) $channel->name, $group);
    }

    public static function taskChatsReady(): bool
    {
        return self::tablesReady() && Schema::hasColumn('chat_channels', 'task_id');
    }

    /**
     * Whether the viewer may close (mark Done) the task behind a task chat.
     * Uses the same rule as the Tasks page status change: assignor, assignee or task admin.
     */
    public static function canCloseTask(?User $user, ?Task $task): bool
    {
        if (! $user || ! $task || $task->trashed()) {
            return false;
        }
        if (in_array((string) $task->status, ['Done', 'Archived'], true)) {
            return false;
        }

        return \Illuminate\Support\Facades\Gate::forUser($user)->allows('updateStatus', $task);
    }

    /**
     * One discussion channel per task: the opener plus the task's assignor and assignee(s).
     * Membership is re-synced on every open so reassigned people get access.
     */
    public static function taskChannel(Task $task, User $opener): ChatChannel
    {
        abort_unless(self::taskChatsReady(), 503, 'Task chat is not set up yet. Run the migrations.');

        $title = trim((string) $task->title) ?: 'Task';
        $name = Str::limit('#'.$task->id.' '.$title, 120, '…');

        $channel = ChatChannel::query()->where('task_id', $task->id)->first();
        $created = false;
        if (! $channel) {
            $channel = ChatChannel::query()->create([
                'type' => ChatChannel::TYPE_TASK,
                'name' => $name,
                'topic' => Str::limit($title, 250, '…'),
                'task_id' => $task->id,
                'created_by' => $opener->id,
            ]);
            $created = true;
        } elseif ($channel->name !== $name || $channel->is_archived) {
            $channel->name = $name;
            $channel->is_archived = false;
            $channel->save();
        }

        $ids = array_values(array_unique(array_merge([(int) $opener->id], self::taskPeopleIds($task))));
        foreach ($ids as $id) {
            self::ensureMember($channel, $id);
        }

        if ($created) {
            $people = self::formatNameList(
                User::query()->whereIn('id', array_values(array_diff($ids, [(int) $opener->id])))->orderBy('name')->pluck('name')->all()
            );
            self::postSystemNotice(
                $channel,
                $opener->name.' started the discussion for task #'.$task->id.($people !== '' ? ' with '.$people : ''),
                'task'
            );
        }

        return $channel;
    }

    /**
     * Task assignor / assign_to hold emails (comma-separated for multi-assign); older rows hold names.
     *
     * @return list<int>
     */
    public static function taskPeopleIds(Task $task): array
    {
        $tokens = [];
        foreach ([(string) ($task->getAttributes()['assignor'] ?? ''), (string) ($task->assign_to ?? '')] as $raw) {
            foreach (preg_split('/\s*,\s*/', trim($raw)) ?: [] as $token) {
                if (trim($token) !== '') {
                    $tokens[] = trim($token);
                }
            }
        }
        if ($tokens === []) {
            return [];
        }

        $emails = array_values(array_filter($tokens, static fn ($t) => str_contains($t, '@')));
        $names = array_values(array_diff($tokens, $emails));

        $ids = [];
        if ($emails !== []) {
            $ids = User::query()->whereIn('email', $emails)->pluck('id')->all();
        }
        if ($names !== []) {
            $ids = array_merge($ids, User::query()->whereIn('name', $names)->pluck('id')->all());
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * Deleting a task removes its discussion entirely (channel, members, messages and per-message rows).
     *
     * @param  iterable<int|string>  $taskIds
     */
    public static function deleteTaskChats(iterable $taskIds): void
    {
        $ids = [];
        foreach ($taskIds as $id) {
            if ((int) $id > 0) {
                $ids[] = (int) $id;
            }
        }
        if ($ids === [] || ! self::taskChatsReady()) {
            return;
        }

        $channelIds = ChatChannel::query()->whereIn('task_id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($channelIds === []) {
            return;
        }

        $memberUserIds = ChatChannelMember::query()->whereIn('channel_id', $channelIds)->pluck('user_id')->unique()->all();
        DB::transaction(function () use ($channelIds) {
            $messageIds = ChatMessage::withoutGlobalScopes()->whereIn('channel_id', $channelIds)->pluck('id')->all();
            foreach (array_chunk($messageIds, 1000) as $chunk) {
                foreach (['chat_reactions', 'chat_bookmarks', 'chat_message_archives'] as $table) {
                    if (Schema::hasTable($table)) {
                        DB::table($table)->whereIn('message_id', $chunk)->delete();
                    }
                }
            }
            DB::table('chat_messages')->whereIn('channel_id', $channelIds)->delete();
            ChatChannelMember::query()->whereIn('channel_id', $channelIds)->delete();
            ChatChannel::query()->whereIn('id', $channelIds)->delete();
        });

        foreach ($memberUserIds as $userId) {
            self::forgetUnreadCache((int) $userId);
        }
    }

    /**
     * @param  list<string|null>  $names
     */
    public static function formatNameList(array $names): string
    {
        $names = array_values(array_filter(array_map(static fn ($n) => trim((string) $n), $names)));
        $count = count($names);
        if ($count === 0) {
            return '';
        }
        if ($count === 1) {
            return $names[0];
        }
        if ($count === 2) {
            return $names[0].' and '.$names[1];
        }

        return implode(', ', array_slice($names, 0, -1)).' and '.$names[$count - 1];
    }

    public static function postSystemNotice(ChatChannel $channel, string $body, string $command): ChatMessage
    {
        return ChatMessage::query()->create([
            'channel_id' => $channel->id,
            'user_id' => null,
            'is_bot' => true,
            'bot_name' => self::BOT_NAME,
            'body' => $body,
            'command' => $command,
        ]);
    }

    /**
     * @param  list<int>  $userIds
     */
    public static function announceAdded(User $actor, ChatChannel $channel, array $userIds): ?ChatMessage
    {
        $userIds = array_values(array_unique(array_filter(
            array_map('intval', $userIds),
            static fn ($id) => $id > 0 && $id !== (int) $actor->id
        )));
        if ($userIds === []) {
            return null;
        }
        $list = self::formatNameList(
            User::query()->whereIn('id', $userIds)->orderBy('name')->pluck('name')->all()
        );
        if ($list === '') {
            return null;
        }

        return self::postSystemNotice($channel, $actor->name.' added '.$list, 'member');
    }

    /**
     * @param  list<int>  $userIds
     */
    public static function announceRemoved(User $actor, ChatChannel $channel, array $userIds): ?ChatMessage
    {
        $userIds = array_values(array_unique(array_filter(
            array_map('intval', $userIds),
            static fn ($id) => $id > 0
        )));
        if ($userIds === []) {
            return null;
        }
        $list = self::formatNameList(
            User::query()->whereIn('id', $userIds)->orderBy('name')->pluck('name')->all()
        );
        if ($list === '') {
            return null;
        }

        return self::postSystemNotice($channel, $actor->name.' removed '.$list, 'member');
    }

    public static function announceAdminChange(User $actor, ChatChannel $channel, User $target, bool $admin): ChatMessage
    {
        return self::postSystemNotice($channel, $actor->name.($admin ? ' made ' : ' removed ').$target->name.($admin ? ' an admin' : ' as admin'), 'member');
    }

    public static function pruneImplicitPublicMembersOnce(): void
    {
        if (! self::tablesReady()) {
            return;
        }

        Cache::remember('chat_public_member_prune.v2', now()->addYear(), function () {
            self::pruneImplicitPublicMembers();

            return 1;
        });
    }

    public static function pruneImplicitPublicMembers(): void
    {
        if (! self::tablesReady()) {
            return;
        }

        $defaultSlugs = array_values(array_filter(array_map(
            static fn ($def) => (string) ($def['slug'] ?? ''),
            self::defaultPublicChannels()
        )));
        $channels = ChatChannel::query()
            ->where('type', ChatChannel::TYPE_PUBLIC)
            ->where('is_archived', false)
            ->when($defaultSlugs !== [], fn ($q) => $q->whereNotIn('slug', $defaultSlugs))
            ->get();

        foreach ($channels as $channel) {
            self::pruneImplicitPublicChannel($channel);
        }
    }

    public static function pruneImplicitPublicChannel(ChatChannel $channel): void
    {
        if ($channel->type !== ChatChannel::TYPE_PUBLIC || $channel->is_archived) {
            return;
        }
        $defaultSlugs = array_values(array_filter(array_map(
            static fn ($def) => (string) ($def['slug'] ?? ''),
            self::defaultPublicChannels()
        )));
        if (in_array((string) $channel->slug, $defaultSlugs, true)) {
            return;
        }

        $keep = [(int) $channel->created_by];
        $authors = ChatMessage::query()
            ->where('channel_id', $channel->id)
            ->where('is_bot', false)
            ->whereNotNull('user_id')
            ->pluck('user_id');
        foreach ($authors as $id) {
            $keep[] = (int) $id;
        }
        $keep = array_values(array_unique(array_filter($keep)));
        ChatChannelMember::query()
            ->where('channel_id', $channel->id)
            ->whereNotIn('user_id', $keep)
            ->delete();
    }

    /**
     * @return array{ids: list<int>, names: list<string>, count: int}
     */
    public static function memberRoster(ChatChannel $channel, int $limit = 8): array
    {
        $ids = $channel->members()->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all();
        $names = User::query()
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->pluck('name')
            ->map(static fn ($n) => trim((string) $n))
            ->filter()
            ->values()
            ->all();
        $total = count($names);
        $shown = array_slice($names, 0, $limit);
        if ($total > $limit) {
            $shown[] = ($total - $limit).' more';
        }

        return [
            'ids' => $ids,
            'names' => $shown,
            'count' => $total,
        ];
    }

    public static function memberOrFail(User $user, int $channelId): ChatChannel
    {
        $channel = ChatChannel::query()->findOrFail($channelId);
        $isMember = ChatChannelMember::query()
            ->where('channel_id', $channel->id)
            ->where('user_id', $user->id)
            ->exists();

        abort_unless($isMember, 403, 'You are not in this channel.');

        return $channel;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function inboxFor(User $user, bool $bootstrap = true, bool $archivedOnly = false): array
    {
        if ($bootstrap && ! $archivedOnly) {
            self::bootstrap($user);
            Cache::remember('chat_public_member_sync', now()->addHour(), function () {
                self::syncPublicMembers();

                return 1;
            });
        }

        self::pruneImplicitPublicMembersOnce();

        $memberChannelIds = ChatChannelMember::query()
            ->where('user_id', $user->id)
            ->pluck('channel_id');

        $channels = ChatChannel::query()
            ->whereIn('id', $memberChannelIds)
            ->where('is_archived', $archivedOnly)
            ->orderByRaw("FIELD(type, 'bot', 'public', 'private', 'group', 'task', 'dm')")
            ->orderBy('name')
            ->get();

        $unread = self::unreadByChannel($user);
        $visibleByChannel = self::visibleCountsByChannel($user, $channels->pluck('id')->all());
        $lastByChannel = ChatMessage::query()
            ->selectRaw('channel_id, MAX(id) as last_id')
            ->whereIn('channel_id', $channels->pluck('id'))
            ->groupBy('channel_id')
            ->pluck('last_id', 'channel_id');

        // Groups show the avatar of whoever sent the latest message.
        $groupChannelIds = $channels->filter(fn ($c) => $c->type === 'group')->pluck('id')->all();
        $lastSenderAvatarByChannel = [];
        if ($groupChannelIds !== []) {
            $lastGroupMessageIds = collect($groupChannelIds)
                ->map(fn ($id) => (int) ($lastByChannel[$id] ?? 0))
                ->filter()
                ->values()
                ->all();
            if ($lastGroupMessageIds !== []) {
                $senders = ChatMessage::query()
                    ->whereIn('id', $lastGroupMessageIds)
                    ->with('user:id,name,avatar')
                    ->get(['id', 'channel_id', 'user_id', 'is_bot']);
                foreach ($senders as $msg) {
                    $lastSenderAvatarByChannel[(int) $msg->channel_id] = $msg->is_bot
                        ? self::botAvatarUrl()
                        : ($msg->user ? self::avatarUrl($msg->user) : null);
                }
            }
        }

        $reads = ChatChannelMember::query()
            ->where('user_id', $user->id)
            ->whereIn('channel_id', $channels->pluck('id'))
            ->pluck('last_read_message_id', 'channel_id');
        $pinnedIds = [];
        if (Schema::hasColumn('chat_channel_members', 'pinned_at')) {
            $pinnedIds = ChatChannelMember::query()
                ->where('user_id', $user->id)
                ->whereIn('channel_id', $channels->pluck('id'))
                ->whereNotNull('pinned_at')
                ->pluck('channel_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }
        $pinnedLookup = array_flip($pinnedIds);

        $memberCounts = ChatChannelMember::query()
            ->selectRaw('channel_id, COUNT(*) as c')
            ->whereIn('channel_id', $channels->pluck('id'))
            ->groupBy('channel_id')
            ->pluck('c', 'channel_id');
        $memberIdsByChannel = ChatChannelMember::query()
            ->whereIn('channel_id', $channels->pluck('id'))
            ->get(['channel_id', 'user_id'])
            ->groupBy('channel_id')
            ->map(fn ($rows) => $rows->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all());
        $promotedByChannel = self::adminColumnReady()
            ? ChatChannelMember::query()
                ->whereIn('channel_id', $channels->pluck('id'))
                ->where('is_admin', true)
                ->get(['channel_id', 'user_id'])
                ->groupBy('channel_id')
                ->map(fn ($rows) => $rows->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all())
            : collect();

        $peerIds = [];
        foreach ($channels as $channel) {
            if ($channel->isDm() && $channel->dm_key) {
                [$left, $right] = array_map('intval', explode(':', (string) $channel->dm_key, 2) + [0, 0]);
                $peer = $left === (int) $user->id ? $right : $left;
                if ($peer > 0) {
                    $peerIds[] = $peer;
                }
            }
        }
        $peers = $peerIds === []
            ? collect()
            : User::query()->whereIn('id', $peerIds)->get(['id', 'name', 'email', 'avatar'])->keyBy('id');
        $presence = ChatPresence::map($peerIds);

        $taskGroups = [];
        $taskModels = collect();
        $taskIds = $channels->where('type', 'task')->pluck('task_id')->filter()->unique()->values()->all();
        if ($taskIds !== []) {
            $taskModels = Task::query()->whereIn('id', $taskIds)->get()->keyBy('id');
            $taskGroups = $taskModels->pluck('group', 'id')->all();
        }

        $out = [];
        foreach ($channels as $channel) {
            $label = (string) $channel->name;
            if ($channel->type === 'task') {
                $label = self::taskLabel($label, $taskGroups[$channel->task_id] ?? null);
            }
            $peer = null;
            if ($channel->isDm() && $channel->dm_key) {
                [$left, $right] = array_map('intval', explode(':', (string) $channel->dm_key, 2) + [0, 0]);
                $peerId = $left === (int) $user->id ? $right : $left;
                $peer = $peers->get($peerId);
                $label = $peer?->name ?: $label;
            }

            $lastRead = (int) ($reads[$channel->id] ?? 0);
            $lastId = (int) ($lastByChannel[$channel->id] ?? 0);
            $peerPresence = $peer ? ($presence[(int) $peer->id] ?? null) : null;

            $out[] = [
                'id' => (int) $channel->id,
                'type' => $channel->type,
                'name' => $channel->isBotInbox() ? self::BOT_NAME : $label,
                'slug' => $channel->slug,
                'topic' => $channel->topic,
                'unread' => (int) ($unread[$channel->id] ?? 0),
                'has_messages' => (int) ($visibleByChannel[$channel->id] ?? 0) > 0,
                'visible_count' => (int) ($visibleByChannel[$channel->id] ?? 0),
                'last_id' => $lastId,
                'last_read_message_id' => $lastRead,
                'first_unread_id' => $lastRead > 0 ? $lastRead + 1 : null,
                'peer_id' => $peer?->id,
                'avatar' => match (true) {
                    $channel->isBotInbox() => self::botAvatarUrl(),
                    in_array($channel->type, ['public', 'private'], true) => self::botAvatarUrl(),
                    $channel->type === 'group' => $lastSenderAvatarByChannel[(int) $channel->id] ?? null,
                    default => self::avatarUrl($peer),
                },
                'member_count' => (int) ($memberCounts[$channel->id] ?? 0),
                'member_ids' => $memberIdsByChannel[$channel->id] ?? [],
                'online' => (bool) ($peerPresence['online'] ?? false),
                'status' => $peerPresence['status'] ?? 'active',
                'last_seen_label' => $peerPresence['last_seen_label'] ?? null,
                'created_by' => (int) $channel->created_by,
                'admin_ids' => array_values(array_unique(array_merge([(int) $channel->created_by], $promotedByChannel[$channel->id] ?? []))),
                'can_manage_members' => self::canManageMembers($user, $channel),
                'can_delete' => self::canDeleteChannel($user, $channel),
                'can_edit' => self::canEditChannel($user, $channel),
                'archived' => (bool) $channel->is_archived,
                'pinned' => isset($pinnedLookup[(int) $channel->id]),
                'task_id' => $channel->isTask() ? (int) $channel->task_id : null,
                'task_url' => $channel->isTask() && $channel->task_id ? url('/tasks?highlight='.(int) $channel->task_id) : null,
                'task_status' => $channel->isTask() ? ($taskModels->get($channel->task_id)?->status) : null,
                'can_close_task' => $channel->isTask() && ! $channel->is_archived
                    && self::canCloseTask($user, $taskModels->get($channel->task_id)),
            ];
        }

        usort($out, function (array $a, array $b) {
            $rank = ['bot' => 0, 'public' => 1, 'private' => 2, 'group' => 3, 'task' => 4, 'dm' => 5];
            $ra = $rank[$a['type']] ?? 9;
            $rb = $rank[$b['type']] ?? 9;
            if ($ra !== $rb) {
                return $ra <=> $rb;
            }
            if (($a['pinned'] ?? false) !== ($b['pinned'] ?? false)) {
                return ($b['pinned'] ?? false) <=> ($a['pinned'] ?? false);
            }
            if (($b['unread'] > 0) !== ($a['unread'] > 0)) {
                return ($b['unread'] > 0) <=> ($a['unread'] > 0);
            }

            return strcasecmp($a['name'], $b['name']);
        });

        return $out;
    }

    /**
     * @return array<int, int>
     */
    public static function unreadByChannel(User $user): array
    {
        if (! self::tablesReady()) {
            return [];
        }

        $rows = ChatMessage::query()
            ->selectRaw('chat_messages.channel_id, COUNT(*) as unread')
            ->join('chat_channel_members as m', function ($join) use ($user) {
                $join->on('m.channel_id', '=', 'chat_messages.channel_id')
                    ->where('m.user_id', '=', $user->id);
            })
            ->where(function ($q) {
                $q->whereNull('m.last_read_message_id')
                    ->orWhereColumn('chat_messages.id', '>', 'm.last_read_message_id');
            })
            ->where(function ($q) use ($user) {
                $q->whereNull('chat_messages.user_id')
                    ->orWhere('chat_messages.user_id', '!=', $user->id);
            });
        self::excludeArchived($rows, $user);
        $rows = $rows
            ->groupBy('chat_messages.channel_id')
            ->pluck('unread', 'channel_id');

        $out = [];
        foreach ($rows as $channelId => $count) {
            $out[(int) $channelId] = (int) $count;
        }

        return $out;
    }

    public static function unreadTotal(?User $user): int
    {
        if (! $user || ! self::tablesReady()) {
            return 0;
        }

        $cacheKey = 'chat_unread_total_'.$user->id;

        return (int) Cache::remember($cacheKey, now()->addSeconds(3), function () use ($user) {
            return (int) array_sum(self::unreadByChannel($user));
        });
    }

    /**
     * Number of live (not archived) chats with at least one unread message.
     * Drives the red count on the topbar chat icon and Task Summary.
     */
    public static function unreadChatCount(?User $user): int
    {
        return self::cachedDotCounts($user)['red'];
    }

    /**
     * Yellow-dot chats: live (not archived) chats that still have visible messages
     * and nothing unread. Drives the yellow count on the topbar chat icon and Task Summary.
     */
    public static function yellowChatCount(?User $user): int
    {
        return self::cachedDotCounts($user)['yellow'];
    }

    /**
     * @return array{red: int, yellow: int}
     */
    private static function cachedDotCounts(?User $user): array
    {
        if (! $user || ! self::tablesReady()) {
            return ['red' => 0, 'yellow' => 0];
        }

        $cacheKey = 'chat_dot_counts_'.$user->id;

        return Cache::remember($cacheKey, now()->addSeconds(3), function () use ($user) {
            $row = self::dotCountsByUser([(int) $user->id])[(int) $user->id] ?? ['red' => 0, 'yellow' => 0];

            return [
                'red' => (int) ($row['red'] ?? 0),
                'yellow' => (int) ($row['yellow'] ?? 0),
            ];
        });
    }

    /**
     * Number of live (not archived) chats this user is in that still have visible
     * messages (read or unread).
     */
    public static function activeChatCount(?User $user): int
    {
        if (! $user || ! self::tablesReady()) {
            return 0;
        }

        $cacheKey = 'chat_active_total_'.$user->id;

        return (int) Cache::remember($cacheKey, now()->addSeconds(3), function () use ($user) {
            $query = ChatMessage::query()
                ->join('chat_channel_members as m', function ($join) use ($user) {
                    $join->on('m.channel_id', '=', 'chat_messages.channel_id')
                        ->where('m.user_id', '=', $user->id);
                })
                ->join('chat_channels as c', function ($join) {
                    $join->on('c.id', '=', 'chat_messages.channel_id')
                        ->where('c.is_archived', '=', 0);
                });
            self::excludeArchived($query, $user);

            return (int) $query->distinct()->count('chat_messages.channel_id');
        });
    }

    /**
     * Red and yellow chat dots, counted per user.
     *
     * Same rules as the topbar chat icon: red is a live chat with unread
     * messages, yellow is a live chat that still has visible messages and
     * nothing unread. Includes every chat type (bot, channels, groups, tasks, DMs).
     * A task chat whose task is Done or Archived does not add to the yellow count.
     *
     * @param  list<int>  $userIds
     * @return array<int, array{red: int, yellow: int}>
     */
    public static function dotCountsByUser(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        $out = [];
        foreach ($userIds as $userId) {
            $out[$userId] = ['red' => 0, 'yellow' => 0];
        }
        if ($userIds === [] || ! self::tablesReady()) {
            return $out;
        }

        $hasArchives = Schema::hasTable('chat_message_archives');

        $unreadQuery = DB::table('chat_channel_members as m')
            ->join('chat_channels as c', function ($join) {
                $join->on('c.id', '=', 'm.channel_id')
                    ->where('c.is_archived', '=', 0);
            })
            ->join('chat_messages as msg', 'msg.channel_id', '=', 'm.channel_id')
            ->whereIn('m.user_id', $userIds)
            ->where(function ($q) {
                $q->whereNull('m.last_read_message_id')
                    ->orWhereColumn('msg.id', '>', 'm.last_read_message_id');
            })
            ->where(function ($q) {
                $q->whereNull('msg.user_id')
                    ->orWhereColumn('msg.user_id', '!=', 'm.user_id');
            });
        if ($hasArchives) {
            $unreadQuery->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('chat_message_archives as cma')
                    ->whereColumn('cma.message_id', 'msg.id')
                    ->whereColumn('cma.user_id', 'm.user_id');
            });
        }
        $unreadRows = $unreadQuery
            ->groupBy('m.user_id', 'm.channel_id')
            ->selectRaw('m.user_id, m.channel_id, COUNT(msg.id) as unread')
            ->get();

        $redChannels = [];
        foreach ($unreadRows as $row) {
            if ((int) $row->unread < 1) {
                continue;
            }
            $redChannels[(int) $row->user_id][(int) $row->channel_id] = true;
        }

        $visibleQuery = DB::table('chat_channel_members as m')
            ->join('chat_channels as c', function ($join) {
                $join->on('c.id', '=', 'm.channel_id')
                    ->where('c.is_archived', '=', 0);
            })
            ->join('chat_messages as msg', 'msg.channel_id', '=', 'm.channel_id')
            ->whereIn('m.user_id', $userIds);
        if ($hasArchives) {
            $visibleQuery->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('chat_message_archives as cma')
                    ->whereColumn('cma.message_id', 'msg.id')
                    ->whereColumn('cma.user_id', 'm.user_id');
            });
        }
        $visibleRows = $visibleQuery
            ->groupBy('m.user_id', 'm.channel_id')
            ->selectRaw('m.user_id, m.channel_id, COUNT(msg.id) as visible')
            ->get();

        $closedTaskChannels = self::closedTaskChannelIds(
            $visibleRows->pluck('channel_id')->map(fn ($id) => (int) $id)->unique()->values()->all()
        );

        foreach ($visibleRows as $row) {
            $userId = (int) $row->user_id;
            $channelId = (int) $row->channel_id;
            if ((int) $row->visible < 1 || ! isset($out[$userId])) {
                continue;
            }
            if (isset($redChannels[$userId][$channelId])) {
                $out[$userId]['red']++;

                continue;
            }
            if (isset($closedTaskChannels[$channelId])) {
                continue;
            }
            $out[$userId]['yellow']++;
        }

        return $out;
    }

    /**
     * Task chats whose linked task is Done, Archived, deleted, or missing.
     *
     * @param  list<int>  $channelIds
     * @return array<int, true>
     */
    private static function closedTaskChannelIds(array $channelIds): array
    {
        $channelIds = array_values(array_unique(array_filter(array_map('intval', $channelIds))));
        if ($channelIds === [] || ! Schema::hasColumn('chat_channels', 'task_id') || ! Schema::hasTable('tasks')) {
            return [];
        }

        $taskChannels = DB::table('chat_channels')
            ->whereIn('id', $channelIds)
            ->where('type', ChatChannel::TYPE_TASK)
            ->whereNotNull('task_id')
            ->pluck('task_id', 'id');
        if ($taskChannels->isEmpty()) {
            return [];
        }

        $openQuery = DB::table('tasks')
            ->whereIn('id', $taskChannels->values()->all())
            ->whereNotIn('status', ['Done', 'Archived']);
        if (Schema::hasColumn('tasks', 'deleted_at')) {
            $openQuery->whereNull('deleted_at');
        }
        $openLookup = array_flip($openQuery->pluck('id')->map(fn ($id) => (int) $id)->all());

        $closed = [];
        foreach ($taskChannels as $channelId => $taskId) {
            if (! isset($openLookup[(int) $taskId])) {
                $closed[(int) $channelId] = true;
            }
        }

        return $closed;
    }

    public static function forgetUnreadCacheForTask(int $taskId): void
    {
        if ($taskId < 1 || ! self::taskChatsReady()) {
            return;
        }

        $channelIds = ChatChannel::query()->where('task_id', $taskId)->pluck('id')->all();
        if ($channelIds === []) {
            return;
        }

        $userIds = ChatChannelMember::query()
            ->whereIn('channel_id', $channelIds)
            ->pluck('user_id')
            ->unique()
            ->all();
        foreach ($userIds as $userId) {
            self::forgetUnreadCache((int) $userId);
        }
    }

    public static function forgetUnreadCache(int $userId): void
    {
        Cache::forget('chat_unread_total_'.$userId);
        Cache::forget('chat_active_total_'.$userId);
        Cache::forget('chat_unread_chats_'.$userId);
        Cache::forget('chat_dot_counts_'.$userId);
        Cache::forget('chat_inbox_'.$userId);
    }

    public static function markRead(User $user, ChatChannel $channel, ?int $messageId = null): void
    {
        $maxId = $messageId ?: (int) ChatMessage::query()
            ->where('channel_id', $channel->id)
            ->max('id');

        if ($maxId < 1) {
            return;
        }

        $member = ChatChannelMember::query()
            ->where('channel_id', $channel->id)
            ->where('user_id', $user->id)
            ->first();
        if (! $member) {
            return;
        }

        $previous = (int) $member->last_read_message_id;
        if ($maxId < $previous || ($maxId === $previous && $member->last_read_at)) {
            return;
        }

        $member->last_read_message_id = $maxId;
        $member->last_read_at = now();
        $member->save();

        self::forgetUnreadCache((int) $user->id);
    }

    /**
     * @return Collection<int, User>
     */
    public static function resolveMentions(string $text): Collection
    {
        preg_match_all('/@([A-Za-z0-9._-]+)/', $text, $matches);
        $tokens = array_values(array_unique(array_map('strtolower', $matches[1] ?? [])));
        $tokens = array_values(array_filter($tokens, fn ($t) => $t !== 'invent'));
        if ($tokens === []) {
            return collect();
        }

        $users = self::activeUsersQuery()->get(['id', 'name', 'email']);
        $found = collect();

        foreach ($tokens as $token) {
            $match = $users->first(function (User $u) use ($token) {
                $email = strtolower(trim((string) $u->email));
                $local = (string) (strstr($email, '@', true) ?: $email);
                $name = strtolower(trim((string) $u->name));
                $first = strtolower((string) (explode(' ', $name)[0] ?? ''));
                $slug = strtolower((string) preg_replace('/[^a-z0-9]+/', '', $name));

                return $local === $token
                    || $email === $token
                    || $first === $token
                    || $slug === $token
                    || ($name !== '' && str_starts_with($name, $token));
            });
            if ($match) {
                $found->put($match->id, $match);
            }
        }

        return $found->values();
    }

    /**
     * @return list<int>
     */
    public static function mentionIds(string $text): array
    {
        return self::resolveMentions($text)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public static function avatarUrl(?User $user): ?string
    {
        if (! $user || ! $user->avatar) {
            return asset('images/users/avatar-2.jpg');
        }

        $avatar = (string) $user->avatar;
        if (Str::startsWith($avatar, ['http://', 'https://', '/'])) {
            return $avatar;
        }

        return asset('storage/'.$avatar);
    }

    public static function formatBody(?string $body): string
    {
        $text = e((string) $body);
        $text = preg_replace(
            '~(https?://[^\s<]+)~i',
            '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>',
            $text
        ) ?? $text;
        $text = preg_replace(
            '/@(channel|everyone|[A-Za-z0-9._-]+)/',
            '<span class="invent-chat-mention">@$1</span>',
            $text
        ) ?? $text;

        return nl2br($text);
    }

    public static function seenTimeLabel(mixed $at): string
    {
        if (! $at) {
            return '';
        }

        $tz = TaskBusinessTime::tz();
        $local = $at instanceof \Carbon\CarbonInterface
            ? $at->copy()->timezone($tz)
            : \Carbon\Carbon::parse($at)->timezone($tz);
        $now = now($tz);

        if ($local->isSameDay($now)) {
            return $local->format('g:i A');
        }
        if ($local->isSameYear($now)) {
            return $local->format('M j, g:i A');
        }

        return $local->format('M j, Y g:i A');
    }

    public static function isImageName(?string $name): bool
    {
        $ext = strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION));

        return in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
    }

    /**
     * @param  list<int>  $messageIds
     * @return array<int, array{seen: bool, seen_by: list<array{id: int, name: string}>, seen_label: string}>
     */
    public static function receiptsFor(ChatChannel $channel, array $messageIds, int $viewerId): array
    {
        $messageIds = array_values(array_filter(array_map('intval', $messageIds)));
        if ($messageIds === []) {
            return [];
        }

        $members = ChatChannelMember::query()
            ->where('channel_id', $channel->id)
            ->where('user_id', '!=', $viewerId)
            ->get(['user_id', 'last_read_message_id', 'last_read_at']);

        $users = User::query()
            ->whereIn('id', $members->pluck('user_id'))
            ->get(['id', 'name'])
            ->keyBy('id');

        $out = [];
        foreach ($messageIds as $mid) {
            $seenBy = [];
            foreach ($members as $member) {
                if ((int) $member->last_read_message_id >= $mid) {
                    $person = $users->get($member->user_id);
                    if ($person) {
                        $seenAtLabel = self::seenTimeLabel($member->last_read_at);
                        $seenBy[] = [
                            'id' => (int) $person->id,
                            'name' => (string) $person->name,
                            'seen_at_label' => $seenAtLabel,
                        ];
                    }
                }
            }
            $label = 'Sent';
            if ($seenBy !== []) {
                $shown = collect($seenBy)->take(3);
                if ($channel->isDm() || $channel->isBotInbox()) {
                    $when = (string) ($shown->first()['seen_at_label'] ?? '');
                    $label = trim('Seen '.$when);
                } else {
                    $label = 'Seen by '.$shown->map(function (array $person) {
                        return trim($person['name'].' '.($person['seen_at_label'] ?? ''));
                    })->implode(', ');
                }
            }
            $out[$mid] = [
                'seen' => $seenBy !== [],
                'seen_by' => $seenBy,
                'seen_label' => $label,
            ];
        }

        return $out;
    }

    /**
     * @param  array{seen?: bool, seen_by?: list<array{id: int, name: string}>, seen_label?: string}|null  $receipt
     * @return array<string, mixed>
     */
    public static function serializeMessage(ChatMessage $message, ?array $receipt = null): array
    {
        $user = $message->relationLoaded('user') ? $message->user : $message->user()->first();
        $tz = TaskBusinessTime::tz();
        $forwarded = null;
        if ($message->forwarded_from_id) {
            $orig = $message->relationLoaded('forwardedFrom')
                ? $message->forwardedFrom
                : $message->forwardedFrom()->with('user:id,name')->first();
            if ($orig) {
                $origUser = $orig->user;
                $forwarded = [
                    'id' => (int) $orig->id,
                    'name' => $orig->is_bot ? self::botDisplayName($orig->bot_name) : ($origUser->name ?? 'Member'),
                    'preview' => Str::limit(trim((string) ($orig->body ?: $orig->attachment_name ?: 'Attachment')), 140),
                ];
            }
        }

        $deleted = $message->deleted_at !== null;

        return [
            'id' => (int) $message->id,
            'client_id' => $message->client_id,
            'channel_id' => (int) $message->channel_id,
            'parent_id' => $message->parent_id ? (int) $message->parent_id : null,
            'user_id' => $message->user_id ? (int) $message->user_id : null,
            'is_bot' => (bool) $message->is_bot,
            'bot_name' => $message->is_bot ? self::botDisplayName($message->bot_name) : ($message->bot_name ?: self::BOT_NAME),
            'name' => $message->is_bot
                ? self::botDisplayName($message->bot_name)
                : ($user->name ?? 'Member'),
            'avatar' => $message->is_bot ? self::botAvatarUrl() : self::avatarUrl($user),
            'body' => $deleted ? null : $message->body,
            'html' => $deleted ? '<em>This message was deleted.</em>' : self::formatBody($message->body),
            'attachment_url' => (! $deleted && $message->attachment_path) ? route('chat.file', $message->id) : null,
            'attachment_name' => $deleted ? null : $message->attachment_name,
            'attachment_is_image' => self::isImageName($message->attachment_name),
            'command' => $message->command,
            'forwarded' => $forwarded,
            'reply_to_id' => $message->reply_to_id ? (int) $message->reply_to_id : null,
            'reply_to' => $message->reply_to_id
                ? ($message->reply_to_preview ?? self::replyPreview(ChatMessage::query()->with('user:id,name')->find($message->reply_to_id)))
                : null,
            'edited' => (bool) $message->edited_at,
            'deleted' => $deleted,
            'pinned' => (bool) $message->pinned_at,
            'task_id' => $message->task_id ? (int) $message->task_id : null,
            'task_url' => $message->task_id ? url('/tasks?highlight='.$message->task_id) : null,
            'reply_count' => (int) ($message->reply_count ?? 0),
            'reactions' => $message->reaction_summary ?? [],
            'bookmarked' => (bool) ($message->bookmarked ?? false),
            'seen' => (bool) ($receipt['seen'] ?? false),
            'seen_by' => $receipt['seen_by'] ?? [],
            'seen_label' => $receipt['seen_label'] ?? ($message->user_id ? 'Sent' : ''),
            'created_at' => optional($message->created_at)->toIso8601String(),
            'created_label' => optional($message->created_at)->timezone($tz)->format('g:i A'),
            'permalink' => url('/chat?channel='.$message->channel_id.'&message='.$message->id),
        ];
    }

    /**
     * Short quote of a message for the WhatsApp-style reply block.
     *
     * @return array{id: int, name: string, preview: string, has_file: bool, deleted: bool}|null
     */
    public static function replyPreview(?ChatMessage $orig): ?array
    {
        if (! $orig) {
            return null;
        }
        $deleted = $orig->deleted_at !== null;
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $orig->body)) ?? '');
        if ($text === '' && $orig->attachment_name) {
            $text = self::isImageName($orig->attachment_name) ? 'Photo' : (string) $orig->attachment_name;
        }

        return [
            'id' => (int) $orig->id,
            'name' => $orig->is_bot ? self::botDisplayName($orig->bot_name) : (($orig->user->name ?? null) ?: 'Member'),
            'preview' => $deleted ? 'This message was deleted.' : Str::limit($text, 140),
            'has_file' => ! $deleted && (bool) $orig->attachment_name,
            'deleted' => $deleted,
        ];
    }

    public static function canEditMessage(?User $user, ChatMessage $message): bool
    {
        if (! $user || $message->is_bot || $message->deleted_at) {
            return false;
        }

        return (int) $message->user_id === (int) $user->id;
    }

    public static function canDeleteMessage(?User $user, ChatMessage $message): bool
    {
        return self::canEditMessage($user, $message);
    }

    public static function excludeArchived($query, User $user): void
    {
        if (! Schema::hasTable('chat_message_archives')) {
            return;
        }

        $query->whereNotExists(function ($q) use ($user) {
            $q->selectRaw('1')
                ->from('chat_message_archives as cma')
                ->whereColumn('cma.message_id', 'chat_messages.id')
                ->where('cma.user_id', $user->id);
        });
    }

    public static function archiveMessageFor(User $user, ChatMessage $message): void
    {
        if (! Schema::hasTable('chat_message_archives')) {
            return;
        }

        ChatMessageArchive::query()->firstOrCreate([
            'user_id' => $user->id,
            'message_id' => $message->id,
        ]);
        self::forgetUnreadCache((int) $user->id);
    }

    public static function unarchiveMessageFor(User $user, ChatMessage $message): void
    {
        if (! Schema::hasTable('chat_message_archives')) {
            return;
        }

        ChatMessageArchive::query()
            ->where('user_id', $user->id)
            ->where('message_id', $message->id)
            ->delete();
        self::forgetUnreadCache((int) $user->id);
    }

    public static function channelHasVisibleMessages(User $user, int $channelId): bool
    {
        return (int) (self::visibleCountsByChannel($user, [$channelId])[$channelId] ?? 0) > 0;
    }

    /**
     * Messages still visible to this user. Rows they archived for themselves are left out.
     *
     * @param  list<int>  $channelIds
     * @return array<int, int>
     */
    public static function visibleCountsByChannel(User $user, array $channelIds): array
    {
        $channelIds = array_values(array_unique(array_filter(array_map('intval', $channelIds))));
        if ($channelIds === [] || ! self::tablesReady()) {
            return [];
        }

        $query = ChatMessage::query()
            ->selectRaw('chat_messages.channel_id, COUNT(*) as visible_count')
            ->whereIn('chat_messages.channel_id', $channelIds);
        self::excludeArchived($query, $user);
        $rows = $query->groupBy('chat_messages.channel_id')->pluck('visible_count', 'channel_id');

        $out = [];
        foreach ($rows as $channelId => $count) {
            $out[(int) $channelId] = (int) $count;
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function archivedMessagesFor(User $user, int $limit = 200): array
    {
        if (! Schema::hasTable('chat_message_archives') || ! self::tablesReady()) {
            return [];
        }

        $memberIds = ChatChannelMember::query()
            ->where('user_id', $user->id)
            ->pluck('channel_id');
        $archives = ChatMessageArchive::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
        if ($archives->isEmpty()) {
            return [];
        }

        $messages = ChatMessage::query()
            ->with('user:id,name')
            ->whereIn('id', $archives->pluck('message_id'))
            ->whereIn('channel_id', $memberIds)
            ->get()
            ->keyBy('id');
        $channels = ChatChannel::query()
            ->whereIn('id', $messages->pluck('channel_id')->unique()->filter()->all())
            ->get()
            ->keyBy('id');

        $peerIds = [];
        foreach ($channels as $channel) {
            if ($channel->isDm() && $channel->dm_key) {
                [$left, $right] = array_map('intval', explode(':', (string) $channel->dm_key, 2) + [0, 0]);
                $peerId = $left === (int) $user->id ? $right : $left;
                if ($peerId > 0) {
                    $peerIds[] = $peerId;
                }
            }
        }
        $peers = $peerIds === []
            ? collect()
            : User::query()->whereIn('id', $peerIds)->pluck('name', 'id');

        $tz = TaskBusinessTime::tz();
        $out = [];
        foreach ($archives as $archive) {
            $message = $messages->get($archive->message_id);
            if (! $message) {
                continue;
            }
            $channel = $channels->get($message->channel_id);
            $channelName = $channel ? (string) $channel->name : 'Chat';
            if ($channel && $channel->isBotInbox()) {
                $channelName = self::BOT_NAME;
            } elseif ($channel && $channel->isDm() && $channel->dm_key) {
                [$left, $right] = array_map('intval', explode(':', (string) $channel->dm_key, 2) + [0, 0]);
                $peerId = $left === (int) $user->id ? $right : $left;
                $channelName = (string) ($peers[$peerId] ?? $channelName);
            }
            $deleted = $message->deleted_at !== null;
            $preview = $deleted
                ? 'This message was deleted.'
                : trim((string) ($message->body ?: $message->attachment_name ?: 'Attachment'));

            $out[] = [
                'id' => (int) $message->id,
                'channel_id' => (int) $message->channel_id,
                'channel_name' => $channelName,
                'name' => $message->is_bot
                    ? self::botDisplayName($message->bot_name)
                    : (string) ($message->user?->name ?? 'Member'),
                'body' => Str::limit($preview, 280),
                'created_label' => optional($message->created_at)->timezone($tz)->format('M j, g:i A'),
                'archived_label' => optional($archive->created_at)->timezone($tz)->format('M j, g:i A'),
            ];
        }

        return $out;
    }

    /**
     * @return array{channel_id: int, has_messages: bool, visible_count: int, channel_unread: int}
     */
    public static function messageVisibilityFor(User $user, ChatMessage $message): array
    {
        $channelId = (int) $message->channel_id;
        $visibleCount = (int) (self::visibleCountsByChannel($user, [$channelId])[$channelId] ?? 0);

        return [
            'channel_id' => $channelId,
            'has_messages' => $visibleCount > 0,
            'visible_count' => $visibleCount,
            'channel_unread' => (int) (self::unreadByChannel($user)[$channelId] ?? 0),
        ];
    }

    public static function canPin(?User $user): bool
    {
        return (bool) $user;
    }

    public static function canAnnounce(?User $user): bool
    {
        return self::canManageChannels($user);
    }

    public static function canManageMembers(?User $user, ChatChannel $channel): bool
    {
        if (! $user || $channel->isBotInbox() || $channel->isDm()) {
            return false;
        }
        if (self::canManageChannels($user)) {
            return true;
        }
        if ((int) $channel->created_by === (int) $user->id) {
            return true;
        }
        if (! ($channel->isGroup() || $channel->isTask() || $channel->type === ChatChannel::TYPE_PRIVATE || $channel->type === ChatChannel::TYPE_PUBLIC)) {
            return false;
        }

        // Like WhatsApp: in groups and channels only admins manage people. Task chats stay open to their members,
        // and so does everything until the is_admin column exists.
        if (self::adminColumnReady() && ! $channel->isTask()) {
            return self::isGroupAdmin($user, $channel);
        }

        return ChatChannelMember::query()
            ->where('channel_id', $channel->id)
            ->where('user_id', $user->id)
            ->exists();
    }

    public static function adminColumnReady(): bool
    {
        static $ready = null;
        if ($ready === null) {
            try {
                $ready = Schema::hasTable('chat_channel_members') && Schema::hasColumn('chat_channel_members', 'is_admin');
            } catch (\Throwable) {
                $ready = false;
            }
        }

        return $ready;
    }

    /** The creator is always an admin; others are admins when promoted. */
    public static function isGroupAdmin(?User $user, ChatChannel $channel): bool
    {
        if (! $user) {
            return false;
        }
        if ((int) $channel->created_by === (int) $user->id) {
            return true;
        }
        if (! self::adminColumnReady()) {
            return false;
        }

        return ChatChannelMember::query()
            ->where('channel_id', $channel->id)
            ->where('user_id', $user->id)
            ->where('is_admin', true)
            ->exists();
    }

    /**
     * Creator plus promoted admins.
     *
     * @return list<int>
     */
    public static function adminIds(ChatChannel $channel): array
    {
        $ids = [(int) $channel->created_by];
        if (self::adminColumnReady()) {
            foreach (ChatChannelMember::query()->where('channel_id', $channel->id)->where('is_admin', true)->pluck('user_id') as $id) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    public static function canDeleteAnyConversation(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $email = strtolower(trim((string) $user->email));

        return in_array($email, ['president@5core.com', 'software@5core.com'], true);
    }

    public static function canDeleteChannel(?User $user, ChatChannel $channel): bool
    {
        if (! $user || $channel->isBotInbox() || $channel->is_archived) {
            return false;
        }
        if (self::canDeleteAnyConversation($user)) {
            return true;
        }

        return self::isCreatorOrDirector($user, $channel);
    }

    /**
     * Edit and delete are limited to the person who created the chat and directors.
     */
    public static function isCreatorOrDirector(?User $user, ChatChannel $channel): bool
    {
        if (! $user) {
            return false;
        }

        return (int) $channel->created_by === (int) $user->id || $user->isDirector();
    }

    /**
     * Rename / change topic. Only real channels and groups; DMs, task chats and the
     * bot inbox get their names from elsewhere.
     */
    public static function canEditChannel(?User $user, ChatChannel $channel): bool
    {
        if (! $user || $channel->is_archived || $channel->isBotInbox() || $channel->isDm() || $channel->isTask()) {
            return false;
        }

        return self::isCreatorOrDirector($user, $channel);
    }

    public static function notifyMode(User $user): string
    {
        if (! Schema::hasTable('chat_notification_prefs')) {
            return 'all';
        }
        $mode = ChatNotificationPref::query()->where('user_id', $user->id)->value('mode');

        return in_array($mode, ['all', 'mentions', 'dms', 'none'], true) ? $mode : 'all';
    }

    public static function notifyTone(User $user): string
    {
        if (! Schema::hasTable('chat_notification_prefs') || ! Schema::hasColumn('chat_notification_prefs', 'tone')) {
            return 'default';
        }
        $tone = ChatNotificationPref::query()->where('user_id', $user->id)->value('tone');

        return in_array($tone, ['default', 'soft', 'bright', 'knock', 'off'], true) ? $tone : 'default';
    }

    /**
     * @return list<int>
     */
    public static function mentionUserIds(string $text, ChatChannel $channel, User $actor): array
    {
        $ids = self::mentionIds($text);
        $lower = strtolower($text);
        $blast = str_contains($lower, '@everyone') || str_contains($lower, '@channel');
        if ($blast && self::canAnnounce($actor)) {
            $ids = array_values(array_unique(array_merge(
                $ids,
                $channel->members()->pluck('user_id')->map(fn ($id) => (int) $id)->all()
            )));
        }

        return array_values(array_filter($ids, fn ($id) => $id !== (int) $actor->id));
    }

    public static function markAllRead(User $user): void
    {
        $ids = ChatChannelMember::query()->where('user_id', $user->id)->pluck('channel_id');
        $maxByChannel = ChatMessage::query()
            ->selectRaw('channel_id, MAX(id) as max_id')
            ->whereIn('channel_id', $ids)
            ->groupBy('channel_id')
            ->pluck('max_id', 'channel_id');
        foreach ($maxByChannel as $channelId => $maxId) {
            $member = ChatChannelMember::query()
                ->where('user_id', $user->id)
                ->where('channel_id', $channelId)
                ->first();
            if (! $member) {
                continue;
            }
            $next = (int) $maxId;
            $previous = (int) $member->last_read_message_id;
            if ($next < $previous || ($next === $previous && $member->last_read_at)) {
                continue;
            }
            $member->last_read_message_id = $next;
            $member->last_read_at = now();
            $member->save();
        }
        self::forgetUnreadCache((int) $user->id);
    }

    /**
     * Queue browser-notification payloads for other members (sync pulls them).
     */
    public static function queueAlerts(ChatMessage $message, ChatChannel $channel, User $actor, array $mentionIds = []): void
    {
        if ($message->deleted_at) {
            return;
        }

        $isDm = $channel->isDm() || $channel->isBotInbox();
        $isThread = (bool) $message->parent_id;
        $preview = Str::limit(trim((string) ($message->body ?: $message->attachment_name ?: 'New message')), 120);
        $title = $isDm
            ? ($actor->name ?: 'Direct message')
            : (($channel->isGroup() || $channel->isTask() ? '' : '#').($channel->name ?: 'Chat'));

        $members = ChatChannelMember::query()
            ->where('channel_id', $channel->id)
            ->where('user_id', '!=', $actor->id)
            ->get(['user_id', 'muted']);

        foreach ($members as $member) {
            if ($member->muted) {
                continue;
            }
            if (ChatPresence::statusFor((int) $member->user_id) === 'dnd') {
                continue;
            }

            $user = User::query()->find($member->user_id);
            if (! $user) {
                continue;
            }

            $mode = self::notifyMode($user);
            $mentioned = in_array((int) $member->user_id, $mentionIds, true);
            $allow = match ($mode) {
                'none' => false,
                'dms' => $isDm,
                'mentions' => $mentioned || $isThread,
                default => true,
            };
            if (! $allow) {
                continue;
            }

            $kind = $mentioned ? 'mention' : ($isThread ? 'thread' : ($isDm ? 'dm' : 'message'));
            $alert = [
                'kind' => $kind,
                'title' => $mentioned ? $actor->name.' mentioned you' : $title,
                'body' => $preview,
                'channel_id' => (int) $channel->id,
                'message_id' => (int) $message->id,
            ];
            $key = 'chat_alerts_'.$member->user_id;
            $cur = Cache::get($key, []);
            if (! is_array($cur)) {
                $cur = [];
            }
            $cur[] = $alert;
            Cache::put($key, array_slice($cur, -20), now()->addMinutes(10));
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function pullAlerts(User $user): array
    {
        $key = 'chat_alerts_'.$user->id;
        $alerts = Cache::pull($key, []);

        return is_array($alerts) ? array_values($alerts) : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function search(User $user, array $filters): array
    {
        $memberIds = ChatChannelMember::query()->where('user_id', $user->id)->pluck('channel_id');
        $q = ChatMessage::query()
            ->with('user:id,name,avatar')
            ->whereIn('channel_id', $memberIds)
            ->orderByDesc('id')
            ->limit(50);
        self::excludeArchived($q, $user);

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';
            $q->where(function ($w) use ($like) {
                $w->where('body', 'like', $like)
                    ->orWhere('attachment_name', 'like', $like);
            });
        }
        if (! empty($filters['user_id'])) {
            $q->where('user_id', (int) $filters['user_id']);
        }
        if (! empty($filters['channel_id'])) {
            $q->where('channel_id', (int) $filters['channel_id']);
        }
        if (! empty($filters['room_type'])) {
            $typeIds = ChatChannel::query()
                ->whereIn('id', $memberIds)
                ->where('type', $filters['room_type'])
                ->pluck('id');
            $q->whereIn('channel_id', $typeIds);
        }
        if (! empty($filters['from'])) {
            $q->whereDate('created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $q->whereDate('created_at', '<=', $filters['to']);
        }
        if (! empty($filters['has_attachment'])) {
            $q->whereNotNull('attachment_path');
        }
        if (! empty($filters['has_mention'])) {
            $q->where(function ($w) use ($user) {
                $w->where('body', 'like', '%@%')
                    ->orWhereJsonContains('mentions', (int) $user->id);
            });
        }

        $channels = ChatChannel::query()->whereIn('id', $memberIds)->get(['id', 'name', 'type'])->keyBy('id');

        return $q->get()->map(function (ChatMessage $m) use ($channels) {
            $ch = $channels->get($m->channel_id);

            return [
                'id' => (int) $m->id,
                'channel_id' => (int) $m->channel_id,
                'channel_name' => $ch?->name,
                'channel_type' => $ch?->type,
                'name' => $m->user->name ?? ($m->is_bot ? self::botDisplayName($m->bot_name) : 'Member'),
                'preview' => Str::limit((string) ($m->body ?: $m->attachment_name), 160),
                'created_label' => optional($m->created_at)->timezone(TaskBusinessTime::tz())->format('M j, g:i A'),
                'has_attachment' => (bool) $m->attachment_path,
                'permalink' => url('/chat?channel='.$m->channel_id.'&message='.$m->id),
            ];
        })->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function directory(User $viewer): array
    {
        $query = self::activeUsersQuery()
            ->where('id', '!=', $viewer->id)
            ->orderBy('name');
        $cols = ['id', 'name', 'email', 'avatar', 'designation', 'org_level'];
        if (Schema::hasColumn('users', 'resource_department_id')) {
            $cols[] = 'resource_department_id';
            if (Schema::hasTable('resource_departments')) {
                $query->with('resourceDepartment:id,name');
            }
        }
        $users = $query->get($cols);
        $presence = ChatPresence::map($users->pluck('id')->map(fn ($id) => (int) $id)->all());

        return $users
            ->map(function (User $u) use ($presence) {
                $p = $presence[(int) $u->id] ?? null;
                $department = trim((string) ($u->resourceDepartment->name ?? ''));
                if ($department === '') {
                    $department = trim((string) ($u->designation ?? ''));
                }
                if ($department === '') {
                    $department = 'Other';
                }

                return [
                    'id' => (int) $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'avatar' => self::avatarUrl($u),
                    'department' => $department,
                    'designation' => $u->designation,
                    'org_level' => $u->org_level,
                    'online' => (bool) ($p['online'] ?? false),
                    'status' => $p['status'] ?? 'active',
                    'last_seen_label' => $p['last_seen_label'] ?? 'Offline',
                ];
            })
            ->all();
    }
}
