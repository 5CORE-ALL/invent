<?php

namespace App\Services\Attendance;

use App\Models\ChatChannel;
use App\Models\User;
use App\Support\ChatWorkspace;

/**
 * Clock Out popup for 5Core Chat messages (5 Core Bot included) the person has not opened yet:
 * the same chats as the red count on the chat icon. No popup when there are none.
 *
 * By default the person may clock out anyway; with `attendance.chat_reply.must_clear` they have to
 * open the chats first. A problem while checking never traps anyone.
 */
class AttendanceChatReplyService
{
    private const LISTED_CHATS = 20;

    /**
     * @return array{chats: int, messages: int, list: list<array{id: int, name: string, unread: int}>, must_clear: bool}|null
     *                                                                                                                       null when nothing is unread
     */
    public function pending(User $user): ?array
    {
        try {
            $unread = ChatWorkspace::unreadByChannel($user);
            $channels = $unread === []
                ? collect()
                : ChatChannel::query()->whereIn('id', array_keys($unread))->where('is_archived', false)->get();
            if ($channels->isEmpty()) {
                return null;
            }

            $list = $channels
                ->sortByDesc(fn (ChatChannel $c) => $unread[(int) $c->id])
                ->values();
            $peers = User::query()
                ->whereIn('id', $list->take(self::LISTED_CHATS)->map(fn (ChatChannel $c) => $this->peerId($c, $user))->filter())
                ->pluck('name', 'id');

            return [
                'chats' => $list->count(),
                'messages' => (int) $list->sum(fn (ChatChannel $c) => $unread[(int) $c->id]),
                'list' => $list->take(self::LISTED_CHATS)
                    ->map(fn (ChatChannel $c) => [
                        'id' => (int) $c->id,
                        'name' => $this->label($c, (string) ($peers[$this->peerId($c, $user)] ?? '')),
                        'unread' => $unread[(int) $c->id],
                    ])
                    ->all(),
                'must_clear' => (bool) config('attendance.chat_reply.must_clear', false),
            ];
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Builds older than `attendance.chat_reply.min_agent_version` do not have the popup. */
    public function enforcedForAgent(?string $agentVersion): bool
    {
        if (! (bool) config('attendance.chat_reply.required', true) || (string) $agentVersion === '') {
            return false;
        }

        return version_compare($agentVersion, (string) config('attendance.chat_reply.min_agent_version', '1.5.7'), '>=');
    }

    /** The other person in a direct message, or null for any other kind of chat. */
    private function peerId(ChatChannel $channel, User $user): ?int
    {
        if (! $channel->isDm() || ! $channel->dm_key) {
            return null;
        }
        [$left, $right] = array_map('intval', explode(':', (string) $channel->dm_key, 2) + [0, 0]);

        return $left === (int) $user->id ? $right : $left;
    }

    private function label(ChatChannel $channel, string $peerName): string
    {
        if ($channel->isBotInbox()) {
            return ChatWorkspace::BOT_NAME;
        }
        $name = $peerName !== '' ? $peerName : (string) $channel->name;

        return in_array($channel->type, [ChatChannel::TYPE_PUBLIC, ChatChannel::TYPE_PRIVATE], true) ? '#'.$name : $name;
    }
}
